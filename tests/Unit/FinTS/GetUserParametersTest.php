<?php

declare(strict_types=1);

namespace Tests\Unit\FinTS;

use Fhp\Protocol\BPD;
use Fhp\Protocol\UPD;
use Gared\FireflyImporter\FinTS\GetUserParameters;
use PHPUnit\Framework\TestCase;

class GetUserParametersTest extends TestCase
{
    public function testReadsCachedParametersWithoutSendingARequest(): void
    {
        $action = new GetUserParameters();
        $upd = new UPD();
        $bpd = $this->createStub(BPD::class);

        self::assertSame([], $action->getNextRequest($bpd, $upd));
        self::assertTrue($action->isDone());
        self::assertSame($upd, $action->getUpd());
    }

    public function testReturnsNullWhenParametersAreUnavailable(): void
    {
        $action = new GetUserParameters();
        $action->getNextRequest($this->createStub(BPD::class), null);

        self::assertNull($action->getUpd());
    }
}
