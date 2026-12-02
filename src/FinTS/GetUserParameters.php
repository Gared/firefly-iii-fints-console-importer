<?php

declare(strict_types=1);

namespace Gared\FireflyImporter\FinTS;

use Fhp\BaseAction;
use Fhp\Protocol\BPD;
use Fhp\Protocol\UPD;

/**
 * Reads the library's effective UPD through its cache-only action interface.
 */
class GetUserParameters extends BaseAction
{
    private ?UPD $upd = null;

    protected function createRequest(BPD $bpd, ?UPD $upd): array
    {
        $this->upd = $upd;
        $this->isDone = true;

        return [];
    }

    public function getUpd(): ?UPD
    {
        $this->ensureDone();

        return $this->upd;
    }
}
