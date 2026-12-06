<?php

declare(strict_types=1);

namespace Gared\FireflyImporter\Console;

use Fhp\Options\FinTsOptions;
use Gared\FireflyImporter\Config\ConfigFileHandlerFactory;
use Gared\FireflyImporter\FinTS\FinTSFactory;
use Gared\FireflyImporter\FinTS\GetUserParameters;
use Gared\FireflyImporter\FinTS\TanModeHandler;
use Gared\FireflyImporter\State\StateHandler;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Logger\ConsoleLogger;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'config:validate')]
class ValidateConfigCommand extends Command
{
    public function __construct(
        private readonly StateHandler $stateHandler = new StateHandler(),
        private readonly FinTSFactory $finTsFactory = new FinTSFactory(),
        private readonly ConfigFileHandlerFactory $configFileHandlerFactory = new ConfigFileHandlerFactory(),
        private readonly TanModeHandler $tanModeHandler = new TanModeHandler(),
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Check if a configuration file is valid')
            ->addArgument('file', InputArgument::REQUIRED, 'The configuration file');
    }

    public function __invoke(InputInterface $input, SymfonyStyle $io): int
    {
        $configFileHandler = $this->configFileHandlerFactory->create();

        $filePath = $input->getArgument('file');
        if (is_string($filePath) === false) {
            throw new InvalidArgumentException('The configuration file must be a string');
        }

        $config = $configFileHandler->load($filePath);

        $finTs = $this->finTsFactory->create($config, $this->stateHandler->load($config->code));
        $finTs->setLogger(new ConsoleLogger($io));
        $finTs->forgetDialog();

        $login = $finTs->login();
        $this->tanModeHandler->handle($finTs, $login, $io);
        $login->ensureDone();

        $finTsOptions = new FinTsOptions();
        $finTsOptions->bankCode = $config->code;

        $this->stateHandler->persist($finTs, $finTsOptions);

        $userParameters = new GetUserParameters();
        $finTs->execute($userParameters);
        $upd = $userParameters->getUpd();

        if ($upd === null) {
            $io->error('UPD information not found');

            return self::FAILURE;
        }

        $io->success('The configuration file is valid!');

        return self::SUCCESS;
    }
}
