<?php

declare(strict_types=1);

namespace Tests\Tp3;

use App\Domain\Ports\LlmCallFailed;
use App\Domain\Ports\Message;
use App\Infrastructure\Llm\CoupeCircuit;
use App\Infrastructure\Llm\FakeLlmAdapter;
use App\Infrastructure\Llm\PanneLlm;
use App\Infrastructure\Llm\RepliLlm;
use App\Infrastructure\Llm\RetryLlm;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class RepliLlmTest extends TestCase
{
    public function test_en_ligne_en_panne_le_local_repond_et_le_circuit_s_ouvre(): void
    {
        Sleep::fake();
        $enLigne = PanneLlm::toujours(503);
        $repli = new RepliLlm([
            [new RetryLlm($enLigne, 3), new CoupeCircuit('http', 3, 30)],
            [new FakeLlmAdapter('Réponse locale.'), new CoupeCircuit('ollama', 3, 30)],
        ]);

        foreach (range(1, 5) as $requete) {
            $this->assertSame('Réponse locale.', $repli->next([Message::user('Question')], [])->text);
        }

        // Requêtes 1 à 3 : trois essais chacune. Requêtes 4 et 5 : aucun.
        $this->assertSame(9, $enLigne->appels);
    }

    public function test_tout_en_panne_leve_une_exception(): void
    {
        $repli = new RepliLlm([[PanneLlm::toujours(503), new CoupeCircuit('http', 1, 30)]]);

        $this->assertThrows(fn () => $repli->next([Message::user('a')], []), LlmCallFailed::class);
        // Le circuit est maintenant ouvert : toujours une LlmCallFailed.
        $this->assertThrows(fn () => $repli->next([Message::user('b')], []), LlmCallFailed::class);
    }
}
