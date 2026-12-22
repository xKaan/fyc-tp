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
}
