# Le même outil, avec et sans SDK

Encart de la séquence S2.1 (5 min de lecture). Vous avez lu un outil écrit
à la main, et vous en écrirez un second au TP S2.4 (`chercher_notes`). Voici
le même outil, d'abord tel que le dépôt le définit, puis avec le Laravel AI
SDK et avec Spring AI. Le but n'est pas de choisir : c'est de repérer ce
que le SDK écrit à votre place, et ce qui reste à votre charge.

Les extraits sont adaptés de la documentation et **ne sont pas exécutés** :
`$this->tachesOuvertes()` et `taches.ouvertesLisiblesPar()` sont des méthodes
d'exemple, comme le `weatherService` des documentations. Versions lues le
29 novembre 2026 : `laravel/ai` 1.4.2, Spring AI 2.1.0.

## 1. Notre contrat, sans SDK

Fichier `app/Application/Agent/Tools/ListerTachesOuvertes.php`, abrégé :

```php
public function definition(): ToolDefinition
{
    return new ToolDefinition(
        name: 'lister_taches_ouvertes',
        description: 'Liste les tâches encore ouvertes, pour vérifier qu\'une tâche n\'existe pas déjà. '
            .'Ne renvoie que les tâches des projets de l\'utilisateur.',
        parameters: [
            'type' => 'object',
            'properties' => ['projet' => ['type' => 'string', 'description' => 'Nom exact du projet. Facultatif.']],
            'additionalProperties' => false,
        ],
    );
}

public function run(array $arguments, User $user): ToolResult
{
    $validator = Validator::make($arguments, ['projet' => ['nullable', 'string', 'max:100']]);
    if ($validator->fails()) {
        throw InvalidToolArguments::fromValidator($validator);
    }

    // Les droits sont dans la requête, avec l'utilisateur fourni par l'appelant.
    // ...
}
```

Quatre choses sont écrites par vous : le schéma JSON, la validation, les
droits, et (dans la boucle, hors de cet extrait) la recherche de l'outil, son
appel et le renvoi du résultat.

## 2. Avec le Laravel AI SDK

Un outil est une classe qui implémente `Laravel\Ai\Contracts\Tool`. La commande
`php artisan make:tool` en génère le squelette dans `app/Ai/Tools`.

```php
class ListerTachesOuvertes implements Tool
{
    public function __construct(private User $user) {}

    public function description(): Stringable|string
    {
        return 'Liste les tâches encore ouvertes, pour vérifier qu\'une tâche n\'existe pas déjà. '
            .'Ne renvoie que les tâches des projets de l\'utilisateur.';
    }

    public function schema(JsonSchema $schema): array
    {
        return ['projet' => $schema->string()];
    }

    public function handle(Request $request): Stringable|string
    {
        $valide = $request->validate(['projet' => 'nullable|string|max:100']);

        // Les droits : à appliquer ici, avec $this->user.
        return json_encode($this->tachesOuvertes($this->user, $valide['projet'] ?? null));
    }
}
```

L'agent déclare ses outils dans sa méthode `tools()`, qui renvoie un tableau
d'instances (`new ListerTachesOuvertes($this->user)`).

Ce que le SDK fait :

- Il envoie le contrat au modèle, reconnaît la demande et appelle `handle()`.
- Si `validate()` échoue, les messages de validation sont renvoyés au modèle
  comme résultat de l'outil, qui peut corriger son appel. C'est le rôle de
  notre `InvalidToolArguments`.
- Si un outil lève une exception, la boucle continue : le modèle reçoit
  « The tool call failed: » suivi du message, l'exception est signalée au
  gestionnaire d'exceptions de l'application et un événement `ToolFailed` est
  émis.
- L'attribut `#[MaxSteps]` fixe le nombre maximal d'étapes d'un agent qui
  utilise des outils. C'est notre plafond d'étapes.
- Un outil inconnu n'est réparé que si vous ajoutez l'attribut
  `#[RepairToolCalls]` : le SDK renvoie alors au modèle les noms des outils
  locaux disponibles, comme notre `Toolbox`.

Ce que le SDK ne fait pas à votre place : filtrer par droits. La
documentation ne montre pas de mécanisme qui transmette l'utilisateur à
l'outil ; dans l'exemple de la documentation (`SalesCoach`), l'agent reçoit
l'utilisateur dans son constructeur. Le passer aux outils qu'il instancie est
une façon de faire, pas une fonction du SDK.

## 3. Avec Spring AI

Un outil est une méthode annotée `@Tool`. Le schéma JSON est déduit de la
signature de la méthode, et `@ToolParam` décrit chaque paramètre.

```java
class TacheTools {

    @Tool(description = "Liste les tâches encore ouvertes, pour vérifier qu'une tâche n'existe pas déjà. "
            + "Ne renvoie que les tâches des projets de l'utilisateur.")
    List<TacheDto> listerTachesOuvertes(
            @ToolParam(description = "Nom exact du projet. Facultatif.", required = false) String projet,
            ToolContext toolContext) {

        Long userId = (Long) toolContext.getContext().get("userId");
        // Valider « projet » (100 caractères au plus), puis filtrer par droits dans la requête.
        return taches.ouvertesLisiblesPar(userId, projet);
    }
}

String reponse = ChatClient.create(chatModel)
        .prompt("Quelles tâches sont ouvertes ?")
        .tools(new TacheTools())
        .toolContext(Map.of("userId", 42L))
        .call()
        .content();
```

Ce que le framework fait :

- Il génère le schéma, envoie les contrats, fait tourner la boucle d'appels
  d'outils (le `ToolCallingAdvisor`, ajouté automatiquement au `ChatClient`),
  appelle la méthode et renvoie le résultat.
- Le `ToolContext` transmet l'identité de l'utilisateur (identifiant,
  organisation) à l'outil **sans passer par le modèle**. C'est ce que fait, chez
  nous, le paramètre `$user` de `run()`, qui vient de l'appelant et jamais des
  arguments.
- Par défaut, seuls les outils attachés à la requête peuvent être exécutés
  (`spring.ai.tools.resolution.fallback.enabled=false`) : c'est notre liste
  fermée.

Ce que le framework ne fait pas à votre place : valider les valeurs et
appliquer les droits. Le `ToolContext` apporte l'identité, le filtre reste dans
votre requête.

## 4. L'outil qui écrit : la confirmation

`creer_tache` écrit en base. Dans le dépôt, il implémente `RequiresApproval` :
la boucle l'arrête avant `run()`, appelle `describe()` pour montrer l'action
exacte, et n'exécute qu'après un clic de l'utilisateur.

Les deux SDK ont le même mécanisme, et il est récent.

**Laravel AI SDK.** L'outil implémente le contrat `Approvable` et utilise le
trait `InteractsWithApprovals` : il demande alors une approbation par défaut.
La méthode `needsApproval(Request $request)` permet de décider selon les
arguments, avec `Approval::required('raison')`. Pour reprendre l'exécution, il
faut que l'historique du tour interrompu soit disponible, soit par un agent
`Conversational`, soit en le renvoyant avec `withMessages()` : sinon le SDK
lève une `ApprovalNotResumableException`.

```php
class CreerTache implements Approvable, Tool
{
    use InteractsWithApprovals;

    protected function needsApproval(Request $request): Approval|bool
    {
        return Approval::required('Cette action crée une tâche dans le projet de la note.');
    }
    // description(), handle() et schema() comme pour tout outil
}
```

**Spring AI** (depuis la version 2.1.0). On marque l'outil
`requiresConfirmation = true`. Quand le modèle demande un appel, le
`ToolCallingManager` interrompt toute la réponse (aucun appel de la réponse ne
s'exécute) et le `ToolCallingAdvisor` la renvoie à l'application, qui recueille
une décision par appel : autoriser, ou refuser avec un message. Une
`ToolCallConfirmationPolicy` peut aussi regarder les arguments.

```java
@Tool(description = "Crée une tâche liée à une note", requiresConfirmation = true)
String creerTache(String titre, Long noteId) { ... }
```

Dans les deux cas, le SDK gère la pause et la reprise. Ce que montre
l'interface (l'action exacte : titre, projet, note, échéance), et la
revérification des droits au moment de la confirmation, restent à écrire :
c'est le travail de `describe()` et du second contrôle dans `run()`.

## À retenir

- Le contrat a la même forme partout : un nom, une description, un schéma, une
  fonction qui exécute. Ce que vous avez écrit sans SDK se retrouve, sous un
  autre nom, dans les deux.
- Un SDK évite d'écrire du code, pas de décider : quelles données le modèle voit,
  quels droits s'appliquent, quelle action demande une confirmation.
- Pour l'outil que vous venez de lire, la partie la plus sensible (le filtre par
  droits dans la requête) est la même dans les trois versions.

## Sources (consultées le 29 novembre 2026)

- Laravel LLC (2026), _Laravel AI SDK_, sections Tools, Validating Tool
  Arguments, Repairing Tool Calls, Handling Tool Failures, Agent Configuration
  et Human Tool Approval, https://laravel.com/docs/ai-sdk (`laravel/ai` 1.4.2).
- VMware / Broadcom (2026), _Tool Calling_, Spring AI Reference, version 2.1.0,
  https://docs.spring.io/spring-ai/reference/api/tools.html
- VMware / Broadcom (2026), _Tool Call Confirmation_, Spring AI Reference,
  version 2.1.0,
  https://docs.spring.io/spring-ai/reference/api/tools/tool-call-confirmation.html
