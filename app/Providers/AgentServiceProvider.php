<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Agent\NoteAgent;
use App\Application\Agent\Toolbox;
use App\Application\Agent\Tools\ChercherNotes;
use App\Application\Agent\Tools\CreerTache;
use App\Application\Agent\Tools\ListerTachesOuvertes;
use App\Domain\Ports\LlmPort;
use App\Domain\Ports\NoteSearch;
use App\Domain\Ports\ToolCallingPort;
use App\Infrastructure\Llm\CoupeCircuit;
use App\Infrastructure\Llm\OllamaAdapter;
use App\Infrastructure\Llm\PanneLlm;
use App\Infrastructure\Llm\RepliLlm;
use App\Infrastructure\Llm\RetryLlm;
use App\Infrastructure\Llm\TracedLlm;
use App\Infrastructure\Prompts\PromptFiles;
use App\Infrastructure\Search\KeywordNoteSearch;
use App\Infrastructure\Search\PgvectorNoteSearch;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

/**
 * Assemble l'agent NoteFlow : le port de tool calling, la recherche, les
 * outils autorisés, le prompt et le plafond d'étapes.
 *
 * Passer à la recherche par similarité : NOTEFLOW_SEARCH=vector dans .env.
 * Passer d'Ollama au modèle en ligne : LLM_PROVIDER dans .env, rien ici.
 */
class AgentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // L'agent passe par le repli, et chaque niveau par son retry et son
        // circuit. Niveau 1 : le fournisseur de LLM_PROVIDER. Niveau 2 :
        // Ollama, seulement si le niveau 1 est le fournisseur en ligne.
        $this->app->bind(ToolCallingPort::class, function (Application $app): ToolCallingPort {
            $panne = config('resilience.panne');

            $niveaux = [$this->niveau(
                (string) config('llm.provider'),
                $panne ? PanneLlm::toujours((int) $panne) : $app->make(LlmPort::class),
            )];

            if (config('llm.provider') === 'http') {
                $niveaux[] = $this->niveau('ollama', new OllamaAdapter(
                    (string) config('llm.ollama.host'),
                    (string) config('llm.ollama.model'),
                    (int) config('llm.ollama.timeout'),
                    config('llm.ollama.context_length'),
                ));
            }

            return new RepliLlm($niveaux);
        });

        $this->app->bind(NoteSearch::class, function (Application $app): NoteSearch {
            $recherche = config('noteflow.search');

            return match ($recherche) {
                'keyword' => $app->make(KeywordNoteSearch::class),
                'vector' => DB::connection()->getDriverName() === 'pgsql'
                    ? $app->make(PgvectorNoteSearch::class)
                    : throw new InvalidArgumentException('La recherche vectorielle demande PostgreSQL avec pgvector (DB_CONNECTION=pgsql).'),
                default => throw new InvalidArgumentException(
                    "Recherche inconnue : [{$recherche}]. Valeurs acceptées : keyword, vector."
                ),
            };
        });

        // La liste blanche des outils : l'agent ne peut demander qu'eux.
        $this->app->bind(Toolbox::class, fn (Application $app): Toolbox => new Toolbox(
            $app->make(ChercherNotes::class),
            $app->make(ListerTachesOuvertes::class),
            $app->make(CreerTache::class),
        ));

        $this->app->bind(NoteAgent::class, fn (Application $app): NoteAgent => new NoteAgent(
            $app->make(ToolCallingPort::class),
            $app->make(PromptFiles::class)->load('note-agent', (string) config('llm.prompts.note-agent')),
            $app->make(Toolbox::class),
            (int) config('noteflow.agent.max_steps'),
        ));
    }

    /** @return array{ToolCallingPort, CoupeCircuit} */
    private function niveau(string $nom, ToolCallingPort $llm): array
    {
        // Le journal est contre l'adaptateur : une ligne par appel, retries compris.
        $trace = new TracedLlm(
            $llm,
            $this->app->make(PromptFiles::class)->load('note-agent', (string) config('llm.prompts.note-agent')),
            $nom === 'http' ? 'en-ligne' : 'local',
            (string) config("llm.{$nom}.model", $nom),
        );

        return [
            new RetryLlm($trace, (int) config('resilience.essais')),
            new CoupeCircuit($nom, (int) config('resilience.seuil'), (int) config('resilience.pause')),
        ];
    }
}
