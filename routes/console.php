<?php

use App\Jobs\RunNoteAgent;
use App\Models\User;
use Illuminate\Support\Str;

use App\Infrastructure\Search\NoteIndexer;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('noteflow:index', function (NoteIndexer $indexer) {
    $resultat = $indexer->indexAll();

    $this->info("{$resultat['indexed']} note(s) vectorisée(s), {$resultat['skipped']} déjà à jour.");
})->purpose('Vectorise les notes pour la recherche par similarité (NOTEFLOW_SEARCH=vector)');

// TP S3.1 : met une question dans la file. Relancer avec la même --key rejoue
// la même demande.
Artisan::command('noteflow:ask {question} {--user=alice@noteflow.test} {--key=}', function () {
    $cle = $this->option('key') ?: (string) Str::uuid();

    RunNoteAgent::dispatch(
        $this->argument('question'),
        User::where('email', $this->option('user'))->firstOrFail()->id,
        $cle,
    );

    $this->info("Job mis en file, clé {$cle}");
});
