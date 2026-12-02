<?php

declare(strict_types=1);

namespace UpgradeCheck;

/**
 * One thing a human should look at before or during the upgrade.
 */
final class Finding implements \JsonSerializable
{
    public function __construct(
        public readonly string $rule,
        public readonly string $file,
        public readonly int $line,
        public readonly string $message,
    ) {
    }

    /** @return array{rule: string, file: string, line: int, message: string} */
    public function jsonSerialize(): array
    {
        return ['rule' => $this->rule, 'file' => $this->file, 'line' => $this->line, 'message' => $this->message];
    }
}
