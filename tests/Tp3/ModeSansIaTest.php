<?php

declare(strict_types=1);

namespace Tests\Tp3;

use App\Domain\Ports\ToolCallingPort;
use App\Infrastructure\Llm\FakeLlmAdapter;
use Tests\Tp2\NoteFlowTestCase;

class ModeSansIaTest extends NoteFlowTestCase
{
    public function test_une_panne_affiche_les_notes_trouvees(): void
    {
        $this->app->instance(ToolCallingPort::class, FakeLlmAdapter::failing());

        $this->actingAs($this->user('alice'))
            ->followingRedirects()
            ->post('/agent', ['question' => 'PostgreSQL'])
            ->assertOk()
            ->assertSee("L'IA est indisponible", false)
            ->assertSee($this->notePostgres()->title);
    }

    /**
     * Dans le navigateur, la session est enregistrée en JSON entre la
     * redirection et l'affichage : les notes reviennent en tableaux. Les tests
     * gardent la session en mémoire, donc on refait l'aller-retour ici.
     */
    public function test_les_notes_s_affichent_apres_le_passage_en_session(): void
    {
        $this->app->instance(ToolCallingPort::class, FakeLlmAdapter::failing());

        $this->actingAs($this->user('alice'))
            ->post('/agent', ['question' => 'PostgreSQL'])
            ->assertSessionHas('sans_ia');

        $this->withSession(['sans_ia' => json_decode(json_encode(session('sans_ia')), true)])
            ->get('/agent')
            ->assertOk()
            ->assertSee($this->notePostgres()->title);
    }
}
