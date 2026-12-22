<?php

declare(strict_types=1);

namespace Tests\Tp3;

use App\Domain\Ports\LlmCallFailed;
use App\Domain\Ports\Message;
use App\Infrastructure\Llm\HttpLlmAdapter;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Fourni : vérifie ce que l'exception du port transporte. */
class ErreursHttpTest extends TestCase
{
    public function test_le_429_de_limite_de_debit_est_reessayable(): void
    {
        $erreur = LlmCallFailed::rejected('http', 429, '3', ['rate_limit_exceeded']);

        $this->assertTrue($erreur->reessayable);
        $this->assertSame(3, $erreur->retryAfter);
    }

    public function test_le_429_de_facturation_ne_l_est_pas(): void
    {
        $this->assertFalse(LlmCallFailed::rejected('http', 429, '', [null, 'insufficient_quota'])->reessayable);
    }

    public function test_l_adaptateur_transmet_le_retry_after(): void
    {
        Http::fake(['*' => Http::response(['error' => ['code' => 'rate_limit_exceeded']], 429, ['Retry-After' => '7'])]);

        try {
            (new HttpLlmAdapter('https://exemple.test/v1', null, 'modele', 5))->next([Message::user('a')], []);
            $this->fail('Une exception était attendue.');
        } catch (LlmCallFailed $e) {
            $this->assertSame([429, 7, true], [$e->status, $e->retryAfter, $e->reessayable]);
        }
    }
}
