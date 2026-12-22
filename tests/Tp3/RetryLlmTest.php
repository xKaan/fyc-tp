<?php

declare(strict_types=1);

namespace Tests\Tp3;

use App\Domain\Ports\LlmCallFailed;
use App\Domain\Ports\Message;
use App\Infrastructure\Llm\PanneLlm;
use App\Infrastructure\Llm\RetryLlm;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class RetryLlmTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
    }

    private function appeler(PanneLlm $panne): ?string
    {
        return (new RetryLlm($panne, 3))->next([Message::user('Question')], [])->text;
    }

    public function test_deux_erreurs_temporaires_puis_une_reponse(): void
    {
        $panne = PanneLlm::suite([429, 503]);

        $this->assertSame('Réponse après la panne.', $this->appeler($panne));
        $this->assertSame(3, $panne->appels);
        Sleep::assertSleptTimes(2);
    }

    public function test_trois_essais_au_plus(): void
    {
        $panne = PanneLlm::toujours(503);

        try {
            $this->appeler($panne);
            $this->fail('Une exception était attendue.');
        } catch (LlmCallFailed $e) {
            $this->assertSame(503, $e->status);
        }

        $this->assertSame(3, $panne->appels);
        Sleep::assertSleptTimes(2);
    }

    public function test_une_cle_refusee_n_est_pas_rejouee(): void
    {
        $panne = PanneLlm::toujours(401);

        $this->assertThrows(fn () => $this->appeler($panne), LlmCallFailed::class);
        $this->assertSame(1, $panne->appels);
        Sleep::assertNeverSlept();
    }

    public function test_retry_after_est_un_minimum(): void
    {
        $this->appeler(PanneLlm::suite([429], '9'));

        Sleep::assertSlept(fn ($duree): bool => $duree->totalMilliseconds >= 9000);
    }

    public function test_un_retry_after_trop_long_passe_la_main_au_repli(): void
    {
        $panne = PanneLlm::toujours(429, '3600');

        $this->assertThrows(fn () => $this->appeler($panne), LlmCallFailed::class);
        $this->assertSame(1, $panne->appels);
    }
}
