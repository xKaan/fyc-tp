<?php

declare(strict_types=1);

namespace App\Domain\Ports;

/** Les tokens d'un appel au modèle, tels que le fournisseur les compte. */
final class Usage
{
    public function __construct(
        public readonly int $inputTokens = 0,
        public readonly int $outputTokens = 0,
    ) {}
}
