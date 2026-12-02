<?php

namespace Tests\Support;

use Symfony\Component\Yaml\Yaml;

class OpenApiContractValidator
{
    /** @var array<string, mixed>|null */
    private static ?array $spec = null;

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

    /**
     * Valide une réponse HTTP réelle contre le schéma défini dans `openapi.yaml`.
     *
     * @return list<string> Liste des violations (vide si conforme)
     */
    public function validerReponse(string $methode, string $cheminOpenApi, int $statut, mixed $corpsJson): array
    {
        $spec = self::spec();
        $methodLower = strtolower($methode);

        $pathItem = $spec['paths'][$cheminOpenApi] ?? null;
        if (! is_array($pathItem)) {
            return ["Chemin OpenAPI introuvable : {$cheminOpenApi}"];
        }

        $operation = $pathItem[$methodLower] ?? null;
        if (! is_array($operation)) {
            return ["Méthode {$methode} introuvable sur {$cheminOpenApi}"];
        }

        $responses = $operation['responses'] ?? [];
        $statusKey = (string) $statut;
        $responseDef = $responses[$statusKey] ?? $responses[(int) $statut] ?? null;
        if (! is_array($responseDef)) {
            return ["Statut {$statut} non documenté sur {$methode} {$cheminOpenApi}"];
        }

        $responseDef = $this->resoudreRef($responseDef, $spec);

        $schema = $responseDef['content']['application/json']['schema'] ?? null;
        if ($schema === null) {
            return [];
        }

        return $this->validerSchema($schema, $corpsJson, '$', $spec);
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

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $spec
     * @return list<string>
     */
    private function validerSchema(array $schema, mixed $valeur, string $chemin, array $spec): array
    {
        $schema = $this->resoudreRef($schema, $spec);
        $erreurs = [];

        if (isset($schema['allOf']) && is_array($schema['allOf'])) {
            foreach ($schema['allOf'] as $sousSchema) {
                if (is_array($sousSchema)) {
                    $erreurs = array_merge($erreurs, $this->validerSchema($sousSchema, $valeur, $chemin, $spec));
                }
            }

            return $erreurs;
        }

        if (isset($schema['oneOf']) && is_array($schema['oneOf'])) {
            $valides = 0;
            $details = [];
            foreach ($schema['oneOf'] as $idx => $sousSchema) {
                if (! is_array($sousSchema)) {
                    continue;
                }
                $subErrs = $this->validerSchema($sousSchema, $valeur, $chemin, $spec);
                if ($subErrs === []) {
                    $valides++;
                } else {
                    $details[] = "branche {$idx}: ".implode('; ', $subErrs);
                }
            }

            if ($valides !== 1) {
                $erreurs[] = "{$chemin}: doit satisfaire exactement 1 schéma oneOf ({$valides} valides) [".implode(' | ', $details).']';
            }

            return $erreurs;
        }

        if (isset($schema['anyOf']) && is_array($schema['anyOf'])) {
            foreach ($schema['anyOf'] as $sousSchema) {
                if (is_array($sousSchema) && $this->validerSchema($sousSchema, $valeur, $chemin, $spec) === []) {
                    return [];
                }
            }

            return ["{$chemin}: ne satisfait aucun schéma anyOf"];
        }

        if (array_key_exists('const', $schema)) {
            if ($valeur !== $schema['const']) {
                return ["{$chemin}: attendu const=".json_encode($schema['const']).', reçu '.json_encode($valeur)];
            }

            return [];
        }

        if (isset($schema['enum']) && is_array($schema['enum'])) {
            if (! in_array($valeur, $schema['enum'], true)) {
                $erreurs[] = "{$chemin}: valeur ".json_encode($valeur).' absente de enum ['.implode(', ', array_map('json_encode', $schema['enum'])).']';
            }
        }

        if (isset($schema['type'])) {
            $types = is_array($schema['type']) ? $schema['type'] : [$schema['type']];
            $typeValide = false;

            foreach ($types as $t) {
                if ($this->correspondType((string) $t, $valeur)) {
                    $typeValide = true;
                    break;
                }
            }

            if (! $typeValide) {
                return ["{$chemin}: type attendu [".implode('|', $types).'], reçu '.get_debug_type($valeur)];
            }
        }

        if ($valeur === null) {
            return $erreurs;
        }

        if (is_string($valeur)) {
            if (isset($schema['minLength']) && mb_strlen($valeur) < (int) $schema['minLength']) {
                $erreurs[] = "{$chemin}: longueur < minLength ({$schema['minLength']})";
            }
            if (isset($schema['maxLength']) && mb_strlen($valeur) > (int) $schema['maxLength']) {
                $erreurs[] = "{$chemin}: longueur > maxLength ({$schema['maxLength']})";
            }
            if (isset($schema['pattern']) && is_string($schema['pattern'])) {
                $motif = '/'.str_replace('/', '\\/', $schema['pattern']).'/u';
                if (preg_match($motif, $valeur) !== 1) {
                    $erreurs[] = "{$chemin}: ne correspond pas au pattern {$schema['pattern']} (valeur: ".json_encode(mb_substr($valeur, 0, 80)).')';
                }
            }
        }

        if (is_int($valeur) || is_float($valeur)) {
            if (isset($schema['minimum']) && $valeur < $schema['minimum']) {
                $erreurs[] = "{$chemin}: {$valeur} < minimum ({$schema['minimum']})";
            }
            if (isset($schema['maximum']) && $valeur > $schema['maximum']) {
                $erreurs[] = "{$chemin}: {$valeur} > maximum ({$schema['maximum']})";
            }
        }

        if (is_array($valeur) && isset($schema['items']) && is_array($schema['items'])) {
            if (! array_is_list($valeur)) {
                return ["{$chemin}: tableau liste attendu"];
            }
            if (isset($schema['minItems']) && count($valeur) < (int) $schema['minItems']) {
                $erreurs[] = "{$chemin}: count < minItems ({$schema['minItems']})";
            }
            if (isset($schema['maxItems']) && count($valeur) > (int) $schema['maxItems']) {
                $erreurs[] = "{$chemin}: count > maxItems ({$schema['maxItems']})";
            }
            foreach ($valeur as $idx => $item) {
                $erreurs = array_merge($erreurs, $this->validerSchema($schema['items'], $item, "{$chemin}[{$idx}]", $spec));
            }

            return $erreurs;
        }

        if (is_array($valeur) && (isset($schema['properties']) || isset($schema['required']))) {
            $required = $schema['required'] ?? [];
            foreach ($required as $champ) {
                if (! array_key_exists($champ, $valeur)) {
                    $erreurs[] = "{$chemin}.{$champ}: champ requis manquant";
                }
            }

            $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
            if (($schema['additionalProperties'] ?? true) === false) {
                foreach (array_keys($valeur) as $cle) {
                    if (! array_key_exists($cle, $properties)) {
                        $erreurs[] = "{$chemin}.{$cle}: propriété supplémentaire interdite par additionalProperties: false";
                    }
                }
            }

            foreach ($properties as $cle => $propSchema) {
                if (array_key_exists($cle, $valeur) && is_array($propSchema)) {
                    $erreurs = array_merge($erreurs, $this->validerSchema($propSchema, $valeur[$cle], "{$chemin}.{$cle}", $spec));
                }
            }
        }

        return $erreurs;
    }

    private function correspondType(string $type, mixed $valeur): bool
    {
        return match ($type) {
            'null' => $valeur === null,
            'string' => is_string($valeur),
            'integer' => is_int($valeur),
            'number' => is_int($valeur) || is_float($valeur),
            'boolean' => is_bool($valeur),
            'array' => is_array($valeur) && array_is_list($valeur),
            'object' => is_array($valeur) && ($valeur === [] || ! array_is_list($valeur)),
            default => true,
        };
    }
}
