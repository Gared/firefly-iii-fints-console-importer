<?php

declare(strict_types=1);

namespace Gared\FireflyImporter\FinTS;

use Fhp\BaseAction;
use Fhp\FinTs;
use Fhp\Model\TanMode;
use RuntimeException;
use Symfony\Component\Console\Style\SymfonyStyle;

class TanModeHandler
{
    public function handle(FinTs $finTs, BaseAction $action, SymfonyStyle $io): void
    {
        if ($action->needsTan() === false) {
            return;
        }

        $io->info('The bank requires a TAN. Please follow the instructions below to complete the authentication.');

        $selectedTanMode = $finTs->getSelectedTanMode();

        if ($selectedTanMode === null) {
            throw new RuntimeException('No tan mode was selected');
        }

        if ($selectedTanMode->isDecoupled()) {
            $this->handleDecoupled($finTs, $selectedTanMode, $action, $io);
        } else {
            $this->handleCoupled($finTs, $action, $io);
        }
    }

    private function handleCoupled(FinTs $finTs, BaseAction $action, SymfonyStyle $io): void
    {
        $tanRequest = $action->getTanRequest();
        if ($tanRequest === null) {
            throw new RuntimeException('There is no tan request');
        }

        if ($tanRequest->getChallenge() !== null) {
            $io->info('Instructions: ' . $tanRequest->getChallenge());
        }
        if ($tanRequest->getTanMediumName() !== null) {
            $io->info('Please use this device: ' . $tanRequest->getTanMediumName());
        }

        $tan = $io->askHidden('Please enter your TAN');
        if (is_string($tan) === false || trim($tan) === '') {
            throw new RuntimeException('TAN must not be empty');
        }

        $finTs->submitTan($action, $tan);
    }

    private function handleDecoupled(FinTs $finTs, TanMode $tanMode, BaseAction $action, SymfonyStyle $io): void
    {
        $tanRequest = $action->getTanRequest();
        if ($tanRequest === null) {
            throw new RuntimeException('There is no tan request');
        }

        if ($tanRequest->getChallenge() !== null) {
            $io->info('Instructions: ' . $tanRequest->getChallenge());
        }
        if ($tanRequest->getTanMediumName() !== null) {
            $io->info('Please check this device: ' . $tanRequest->getTanMediumName());
        }

        if ($tanRequest->getChallengeHhdUc()) {
            throw new RuntimeException('The bank requires a challenge response "HHDUC" for decoupled authentication, which is currently not supported by this application.');
        }

        if ($tanMode->allowsAutomatedPolling()) {
            $io->info('Polling server to detect when the decoupled authentication is complete');
            sleep($tanMode->getFirstDecoupledCheckDelaySeconds());
            for ($attempt = 0;
                $tanMode->getMaxDecoupledChecks() === 0 || $attempt < $tanMode->getMaxDecoupledChecks();
                $attempt++) {
                $io->info('Checking if decoupled authentication is complete...');
                if ($finTs->checkDecoupledSubmission($action)) {
                    return;
                }

                sleep($tanMode->getPeriodicDecoupledCheckDelaySeconds());
            }

            throw new RuntimeException('Decoupled authentication was not completed in time. Please try again.');
        }

        if (!$tanMode->allowsManualConfirmation()) {
            throw new RuntimeException('The bank does not allow automated polling or manual confirmation for this TAN mode.');
        }

        if (!$io->confirm('Have you completed the authentication on your device?', false)) {
            throw new RuntimeException('Decoupled authentication was not confirmed.');
        }

        if (!$finTs->checkDecoupledSubmission($action)) {
            throw new RuntimeException('The bank has not confirmed the decoupled authentication.');
        }
    }
}
