<?php

declare(strict_types=1);

namespace Tests\Integration\Console;

use Fhp\BaseAction;
use Fhp\FinTs;
use Fhp\Protocol\BPD;
use Fhp\Protocol\DialogInitialization;
use Fhp\Protocol\UPD;
use Gared\FireflyImporter\Config\Exception\InvalidConfigurationException;
use Gared\FireflyImporter\Console\ValidateConfigCommand;
use Gared\FireflyImporter\FinTS\FinTSFactory;
use Gared\FireflyImporter\FinTS\GetUserParameters;
use Gared\FireflyImporter\State\StateHandler;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

class ValidateConfigCommandTest extends TestCase
{
    private ValidateConfigCommand $command;
    private FinTs&MockObject $finTs;

    protected function setUp(): void
    {
        $this->finTs = $this->createMock(FinTs::class);

        $stateHandler = $this->createStub(StateHandler::class);
        $stateHandler->method('load')->willReturn('serialized-state');
        $finTsFactory = $this->createStub(FinTSFactory::class);
        $finTsFactory->method('create')->willReturn($this->finTs);

        $this->command = new ValidateConfigCommand(
            stateHandler: $stateHandler,
            finTsFactory: $finTsFactory,
        );
    }

    public function testCommandSuccess(): void
    {
        $this->completeUserParameters(new UPD());
        $output = new BufferedOutput();
        $input = new ArrayInput([
            'file' => __DIR__ . '/../Fixtures/config/valid.json',
        ]);

        $result = $this->command->run($input, $output);
        self::assertSame(Command::SUCCESS, $result);
        self::assertStringContainsString('The configuration file is valid!', $output->fetch());
    }

    public function testCommandFailsWhenUserParametersAreMissing(): void
    {
        $this->completeUserParameters(null);
        $output = new BufferedOutput();
        $input = new ArrayInput([
            'file' => __DIR__ . '/../Fixtures/config/valid.json',
        ]);

        $result = $this->command->run($input, $output);

        self::assertSame(Command::FAILURE, $result);
        self::assertStringContainsString('UPD information not found', $output->fetch());
    }

    private function completeUserParameters(?UPD $upd): void
    {
        $login = $this->createMock(DialogInitialization::class);
        $login->expects(self::once())->method('ensureDone');
        $this->finTs->method('login')->willReturn($login);
        $this->finTs->method('execute')->willReturnCallback(
            static function (BaseAction $action) use ($upd): void {
                self::assertInstanceOf(GetUserParameters::class, $action);
                $action->getNextRequest(new BPD(), $upd);
            },
        );
    }

    #[DataProvider('getInvalidFiles')]
    public function testCommandWillFailWithInvalidConfig(string $filePath): void
    {
        $output = new BufferedOutput();
        $input = new ArrayInput([
            'file' => $filePath,
        ]);

        self::expectException(InvalidConfigurationException::class);

        $this->command->run($input, $output);
    }

    public static function getInvalidFiles(): Generator
    {
        yield 'empty file' => [__DIR__ . '/../Fixtures/config/empty.json'];
    }

    public function testCommandWillFailWithoutArgument(): void
    {
        $output = new BufferedOutput();

        self::expectException(RuntimeException::class);

        $this->command->run(new ArrayInput([]), $output);
    }
}
