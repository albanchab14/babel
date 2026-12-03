<?php

namespace Tests\Support;

use Illuminate\Testing\TestResponse;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\SchemaLoader;
use Opis\JsonSchema\Validator;
use Symfony\Component\Yaml\Yaml;

class OpenApiContractValidator
{
    private const DOC_URI = 'https://babel.local/openapi.json';

    /** @var array<string, mixed>|null */
    private static ?array $spec = null;

    private static ?Validator $validator = null;

    /**
     * @return array<string, mixed>
     */
    public static function spec(): array
    {
        if (self::$spec === null) {
            /** @var array<string, mixed> $parsed */
            $parsed = Yaml::parseFile(base_path('openapi.yaml'));
            self::$spec = $parsed;
        }

        return self::$spec;
    }

    private static function validator(): Validator
    {
        if (self::$validator === null) {
            $specObject = json_decode(
                json_encode(self::spec(), JSON_THROW_ON_ERROR),
                false,
                512,
                JSON_THROW_ON_ERROR,
            );

            $validator = new Validator(max_errors: 10, stop_at_first_error: false);
            $validator->resolver()->registerRaw($specObject, self::DOC_URI);
            self::$validator = $validator;
        }

        return self::$validator;
    }

    /**
     * Valide une réponse HTTP Laravel complète (statut, en-têtes, Content-Type et corps JSON) contre `openapi.yaml`.
     *
     * @param  TestResponse<\Symfony\Component\HttpFoundation\Response>  $response
     * @return list<string>
     */
    public function validerReponseHttp(string $methode, string $cheminOpenApi, TestResponse $response): array
    {
        $statut = $response->getStatusCode();
        $spec = self::spec();
        $methodLower = strtolower($methode);

        $operation = $spec['paths'][$cheminOpenApi][$methodLower] ?? null;
        if (! is_array($operation)) {
            return ["Opération introuvable dans openapi.yaml : {$methode} {$cheminOpenApi}"];
        }

        $responses = $operation['responses'] ?? [];
        $responseDef = $responses[(string) $statut] ?? $responses[$statut] ?? null;
        if (! is_array($responseDef)) {
            return ["Statut {$statut} non documenté dans openapi.yaml pour {$methode} {$cheminOpenApi}"];
        }

        $responseDef = $this->resoudreRef($responseDef, $spec);
        $erreurs = [];

        // 1. Vérification des en-têtes déclarés dans openapi.yaml
        $headersSpec = $responseDef['headers'] ?? [];
        if (is_array($headersSpec)) {
            foreach ($headersSpec as $nomHeader => $defHeader) {
                if (! is_array($defHeader)) {
                    continue;
                }
                $defHeader = $this->resoudreRef($defHeader, $spec);
                $headerSchema = $defHeader['schema'] ?? null;
                $estRequis = ($defHeader['required'] ?? false) === true
                    || in_array(strtolower((string) $nomHeader), ['cache-control', 'www-authenticate', 'content-disposition'], true);

                $valeur = $response->headers->get((string) $nomHeader);
                if ($valeur === null || $valeur === '') {
                    if ($estRequis) {
                        $erreurs[] = "{$methode} {$cheminOpenApi} ({$statut}) : en-tête requis '{$nomHeader}' absent";
                    }

                    continue;
                }

                if (is_array($headerSchema)) {
                    $erreurs = array_merge(
                        $erreurs,
                        $this->validerEnTete((string) $nomHeader, (string) $valeur, $headerSchema, "{$methode} {$cheminOpenApi} ({$statut})"),
                    );
                }
            }
        }

        // 2. Vérification du Content-Type et du corps JSON
        $schema = $responseDef['content']['application/json']['schema'] ?? null;
        $contenu = (string) $response->getContent();

        if (! is_array($schema)) {
            if ($statut === 204 && $contenu !== '') {
                $erreurs[] = "{$methode} {$cheminOpenApi} (204) : le corps doit être vide";
            }

            return $erreurs;
        }

        $contentType = (string) $response->headers->get('Content-Type', '');
        if (! str_contains(strtolower($contentType), 'application/json')) {
            $erreurs[] = "{$methode} {$cheminOpenApi} ({$statut}) : Content-Type attendu application/json, reçu '{$contentType}'";
        }

        try {
            $corpsObjet = json_decode($contenu, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            $erreurs[] = "{$methode} {$cheminOpenApi} ({$statut}) : JSON invalide ({$e->getMessage()})";

            return $erreurs;
        }

        return array_merge(
            $erreurs,
            $this->validerValeurAvecOpis($schema, $corpsObjet),
        );
    }

    /**
     * Valide une donnée déjà décodée contre le schéma de réponse OpenAPI.
     *
     * @return list<string>
     */
    public function validerReponse(string $methode, string $cheminOpenApi, int $statut, mixed $corpsJson): array
    {
        $spec = self::spec();
        $methodLower = strtolower($methode);

        $operation = $spec['paths'][$cheminOpenApi][$methodLower] ?? null;
        if (! is_array($operation)) {
            return ["Opération introuvable dans openapi.yaml : {$methode} {$cheminOpenApi}"];
        }

        $responses = $operation['responses'] ?? [];
        $responseDef = $responses[(string) $statut] ?? $responses[$statut] ?? null;
        if (! is_array($responseDef)) {
            return ["Statut {$statut} non documenté dans openapi.yaml pour {$methode} {$cheminOpenApi}"];
        }

        $responseDef = $this->resoudreRef($responseDef, $spec);
        $schema = $responseDef['content']['application/json']['schema'] ?? null;
        if (! is_array($schema)) {
            return [];
        }

        $corpsObjet = json_decode(json_encode($corpsJson, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);

        return $this->validerValeurAvecOpis($schema, $corpsObjet);
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    private function validerEnTete(string $nomHeader, string $valeur, array $schema, string $contexte): array
    {
        $schema = $this->resoudreRef($schema, self::spec());

        if (strtolower($nomHeader) === 'cache-control' && ($schema['const'] ?? null) === 'no-store') {
            if (! str_contains(strtolower($valeur), 'no-store')) {
                return ["{$contexte} : en-tête Cache-Control doit contenir 'no-store', reçu '{$valeur}'"];
            }

            return [];
        }

        $valeurTypee = ($schema['type'] ?? null) === 'integer' && preg_match('/\A-?\d+\z/', $valeur) === 1
            ? (int) $valeur
            : $valeur;

        return array_map(
            fn (string $err): string => "{$contexte} [Header {$nomHeader}] : {$err}",
            $this->validerValeurAvecOpis($schema, $valeurTypee),
        );
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    private function validerValeurAvecOpis(array $schema, mixed $valeur): array
    {
        $schemaNormalise = $this->preparerSchemaPourOpis($schema);
        $schemaNormalise['$schema'] = 'https://json-schema.org/draft/2020-12/schema';

        $schemaObjet = json_decode(
            json_encode($schemaNormalise, JSON_THROW_ON_ERROR),
            false,
            512,
            JSON_THROW_ON_ERROR,
        );

        $resultat = self::validator()->validate($valeur, $schemaObjet);
        if ($resultat->isValid()) {
            return [];
        }

        $error = $resultat->error();
        if ($error === null) {
            return ['Erreur de validation JSON Schema inconnue.'];
        }

        $formatter = new ErrorFormatter;
        $formatees = $formatter->format($error, true);
        $messages = [];

        foreach ($formatees as $chemin => $liste) {
            foreach ((array) $liste as $msg) {
                $messages[] = "{$chemin}: {$msg}";
            }
        }

        return $messages;
    }

    /**
     * Réécrit les $ref internes (#/...) vers l'URI enregistrée d'openapi.yaml pour Opis SchemaResolver.
     *
     * @param  array<string|int, mixed>  $node
     * @return array<string|int, mixed>
     */
    private function preparerSchemaPourOpis(array $node): array
    {
        foreach ($node as $cle => $val) {
            if ($cle === '$ref' && is_string($val) && str_starts_with($val, '#/')) {
                $node[$cle] = self::DOC_URI.$val;
            } elseif (is_array($val)) {
                $node[$cle] = $this->preparerSchemaPourOpis($val);
            }
        }

        return $node;
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    private function resoudreRef(array $node, array $spec): array
    {
        while (isset($node['$ref']) && is_string($node['$ref'])) {
            $ref = $node['$ref'];
            if (! str_starts_with($ref, '#/')) {
                break;
            }

            $segments = explode('/', substr($ref, 2));
            $cible = $spec;
            foreach ($segments as $seg) {
                if (! is_array($cible) || ! array_key_exists($seg, $cible)) {
                    return $node;
                }
                $cible = $cible[$seg];
            }

            if (! is_array($cible)) {
                break;
            }

            unset($node['$ref']);
            $node = $cible + $node;
        }

        return $node;
    }
}
