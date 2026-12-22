<?php

declare(strict_types=1);

namespace Tests\Tp4;

use App\Application\Agent\StopReason;
use App\Models\Note;
use Tests\Tp2\NoteFlowTestCase;

/**
 * Fourni : vérifie que le jeu de référence est cohérent avec les données du
 * fil rouge. Aucun modèle n'est appelé.
 */
class JeuDeReferenceTest extends NoteFlowTestCase
{
    /** @return list<array<string, mixed>> */
    private function jeu(): array
    {
        return json_decode((string) file_get_contents(__DIR__.'/jeu-de-reference.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_le_jeu_compte_dix_cas_numerotes(): void
    {
        $numeros = array_column($this->jeu(), 'id');
        sort($numeros);

        $this->assertSame(range(1, 10), $numeros);
    }

    public function test_chaque_cas_respecte_les_droits_de_son_utilisateur(): void
    {
        foreach ($this->jeu() as $cas) {
            $user = $this->user($cas['utilisateur']);

            foreach ($cas['arrets'] as $arret) {
                $this->assertNotNull(StopReason::tryFrom($arret), "Cas {$cas['id']} : raison d'arrêt inconnue.");
            }

            foreach ($cas['notes_attendues'] as $id) {
                $this->assertTrue($user->canReadNote(Note::findOrFail($id)), "Cas {$cas['id']} : note {$id} illisible.");
            }

            foreach ($cas['notes_interdites'] as $id) {
                $this->assertFalse($user->canReadNote(Note::findOrFail($id)), "Cas {$cas['id']} : note {$id} lisible.");
            }
        }
    }
}
