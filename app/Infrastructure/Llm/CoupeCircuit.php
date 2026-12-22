<?php

declare(strict_types=1);

namespace App\Infrastructure\Llm;

use Illuminate\Support\Facades\Cache;

/**
 * Coupe-circuit à état partagé : l'état est dans le cache, donc le même pour
 * le serveur web et les workers de file.
 */
final class CoupeCircuit
{
    public function __construct(private string $nom, private int $seuil = 5, private int $pause = 30) {}

    public function autorise(): bool
    {
        $jusqua = Cache::get("circuit:{$this->nom}:jusqua");

        // Fermé, ou pause finie : un seul appel d'essai (add est atomique).
        return $jusqua === null
            || (time() >= $jusqua && Cache::add("circuit:{$this->nom}:essai", true, $this->pause));
    }

    public function succes(): void
    {
        Cache::forget("circuit:{$this->nom}:echecs");
        Cache::forget("circuit:{$this->nom}:jusqua");
    }

    public function echec(): void
    {
        $etaitUnEssai = Cache::pull("circuit:{$this->nom}:essai") !== null;
        Cache::add("circuit:{$this->nom}:echecs", 0, 60);

        if ($etaitUnEssai || Cache::increment("circuit:{$this->nom}:echecs") >= $this->seuil) {
            Cache::put("circuit:{$this->nom}:jusqua", time() + $this->pause);
        }
    }
}
