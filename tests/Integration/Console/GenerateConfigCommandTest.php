<?php

declare(strict_types=1);

namespace Console;

use Fhp\BaseAction;
use Fhp\FinTs;
use Fhp\Protocol\BPD;
use Fhp\Protocol\DialogInitialization;
use Fhp\Protocol\UPD;
use Gared\FireflyImporter\Config\ConfigFileHandler;
use Gared\FireflyImporter\Console\GenerateConfigCommand;
use Gared\FireflyImporter\FinTS\FinTSFactory;
use Gared\FireflyImporter\FinTS\FinTSOptionsFactory;
use Gared\FireflyImporter\FinTS\GetUserParameters;
use Gared\FireflyImporter\State\StateHandler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

class GenerateConfigCommandTest extends TestCase
{
    private ApplicationTester $applicationTester;
    private ConfigFileHandler&MockObject $configFileHandler;
    private FinTs&MockObject $finTs;

    protected function setUp(): void
    {
        $finTsOptionsFactory = $this->createStub(FinTSOptionsFactory::class);
        $finTsFactory = $this->createStub(FinTSFactory::class);
        $stateHandler = $this->createStub(StateHandler::class);
        $this->configFileHandler = $this->createMock(ConfigFileHandler::class);
        $this->finTs = $this->createMock(FinTs::class);
        $this->finTs->method('getTanModes')->willReturn([]);
        $login = $this->createMock(DialogInitialization::class);
        $login->expects(self::once())->method('ensureDone');
        $this->finTs->method('login')->willReturn($login);
        $finTsFactory->method('createFromParameters')->willReturn($this->finTs);

        $responses = [
            JsonMockResponse::fromFile(__DIR__ . '/../Fixtures/Firefly/Accounts/single_account.json'),
        ];

        $httpClient = new MockHttpClient($responses);

        $application = new Application();
        $application->addCommands([
            new GenerateConfigCommand(
                stateHandler: $stateHandler,
                finTsOptionsFactory: $finTsOptionsFactory,
                finTsFactory: $finTsFactory,
                configFileHandler: $this->configFileHandler,
                httpClient: $httpClient,
            ),
        ]);
        $application->setAutoExit(false);

        $this->applicationTester = new ApplicationTester($application);
    }

    public function testCommandSuccess(): void
    {
        $this->configFileHandler->expects(self::once())->method('persist');
        $this->completeUserParameters(new UPD());
        $this->setInputs();
        $result = $this->applicationTester->run(['command' => 'config:generate']);

        self::assertSame(Command::SUCCESS, $result);
        self::assertStringContainsString(
            'Successfully created configuration file: mybank',
            $this->applicationTester->getDisplay(),
        );
    }

    public function testMissingUserParametersReturnsFailureAfterSavingConfiguration(): void
    {
        $this->configFileHandler->expects(self::once())->method('persist');
        $this->completeUserParameters(null);
        $this->setInputs();
        $result = $this->applicationTester->run(['command' => 'config:generate']);

        self::assertSame(Command::FAILURE, $result);
        self::assertStringContainsString(
            'UPD information not found',
            $this->applicationTester->getDisplay(),
        );
    }

    private function completeUserParameters(?UPD $upd): void
    {
        $this->finTs->method('execute')->willReturnCallback(
            static function (BaseAction $action) use ($upd): void {
                self::assertInstanceOf(GetUserParameters::class, $action);
                $action->getNextRequest(new BPD(), $upd);
            },
        );
    }

    private function setInputs(): void
    {
        $this->applicationTester->setInputs([
            'https://test.mybaaaank.com', // bank url
            '123 456 789', // bank code (with spaces is wrong)
            '123456789', // bank code (corrected input)
            'testaccount', // username
            'secr3t', // password
            'https://firefly.com/api', // firefly url
            'abc', // firefly access token
            '0', // select first firefly account
        ]);
    }
}
