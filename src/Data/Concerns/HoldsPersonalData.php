<?php

namespace Andremellow\Feedback\Data\Concerns;

use LogicException;

/** Keeps addresses and message texts out of dumps, JSON, caches and queues. */
trait HoldsPersonalData
{
    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['contents' => '[hidden]'];
    }

    /** @return array<string, string> */
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new LogicException(static::class.' holds personal data and cannot be serialized.');
    }
}
