<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Un identifiant par requête, repris par toutes ses lignes de journal. */
final class AssignRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        // À FAIRE (étape 1) : ajouter au contexte de Laravel une clé
        // « request_id » avec un identifiant unique (Str::uuid()).
        return $next($request);
    }
}
