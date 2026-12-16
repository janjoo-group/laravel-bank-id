<?php

namespace Jgroup\BankID\RpApi\Models;

use Jgroup\BankID\Serializers\JsonSerializer;

class StepUpData extends JsonSerializer
{
    public ?bool $mrtd = null;

    public function getMrtd(): ?bool
    {
        return $this->mrtd;
    }

    public function setMrtd(bool $mrtd): void
    {
        $this->mrtd = $mrtd;
    }
}
