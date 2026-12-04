<?php

declare(strict_types=1);

/** Keep UK labelling groups separate from other ingredients people may avoid. */
function allergen_groups(): array
{
    return [
        'UK regulated allergen groups' => [
            'celery' => 'Celery', 'gluten-cereals' => 'Cereals containing gluten', 'crustaceans' => 'Crustaceans',
            'egg' => 'Eggs', 'fish' => 'Fish', 'lupin' => 'Lupin', 'milk' => 'Milk (dairy)',
            'molluscs' => 'Molluscs', 'mustard' => 'Mustard', 'tree-nuts' => 'Tree nuts', 'peanut' => 'Peanuts',
            'sesame' => 'Sesame', 'soya' => 'Soya', 'sulphites' => 'Sulphur dioxide and sulphites',
        ],
        'Other ingredients people may avoid' => [
            'maize' => 'Corn (maize)', 'tomato' => 'Tomatoes', 'orange' => 'Oranges', 'pea' => 'Peas',
        ],
    ];
}

function allergen_labels(): array
{
    return array_merge(...array_values(allergen_groups()));
}

function allergen_states(): array
{
    return ['contains' => 'Listed in the recipe', 'check' => 'Check ingredients or brands', 'not-listed' => 'Not listed in the recipe'];
}

/** Match the actual recipe reviewed, not just its ID or a date that can be reused. */
function allergen_fingerprint(array $recipe): ?string
{
    $parts = [];
    foreach (['title', 'ingredients', 'method', 'notes', 'summary'] as $key) {
        if (in_array($key, ['ingredients', 'method'], true)) {
            $v = $recipe[$key] ?? null;
            if (!is_array($v) || !$v || !array_is_list($v)) return null;
            foreach ($v as $line) {
                if (!is_string($line) || trim($line) === '') return null;
            }
            $parts[] = array_map('trim', $v);
        } else {
            $v = $recipe[$key] ?? '';
            if (!is_string($v)) return null;
            $parts[] = trim($v);
        }
    }
    $json = json_encode($parts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return is_string($json) ? hash('sha256', $json) : null;
}

function recipe_review_record(array $recipe): array
{
    static $starter;
    $starter ??= require __DIR__ . '/starter-allergen-reviews.php';
    $slug = is_string($recipe['slug'] ?? null) ? $recipe['slug'] : '';
    $review = array_key_exists('allergen_review', $recipe) ? $recipe['allergen_review'] : ($starter[$slug] ?? null);
    if (!is_array($review) || !is_string($review['fingerprint'] ?? null) || !is_array($review['states'] ?? null)) return [];
    $fingerprint = allergen_fingerprint($recipe);
    if ($fingerprint === null || !hash_equals($fingerprint, $review['fingerprint'])) return [];
    return $review;
}

function allergen_review(array $recipe): array
{
    $review = recipe_review_record($recipe);
    $trusted = [];
    foreach (allergen_labels() as $key => $label) {
        $state = $review['states'][$key] ?? null;
        if (is_string($state) && isset(allergen_states()[$state])) $trusted[$key] = $state;
    }
    return $trusted;
}

function allergen_matches(array $recipe, array $avoid): bool
{
    if (!$avoid) return true;
    $review = allergen_review($recipe);
    foreach ($avoid as $key) {
        if (($review[$key] ?? '') !== 'not-listed') return false;
    }
    return true;
}

function dietary_filters(): array
{
    return [
        'dairy-free' => 'Dairy-free: no milk ingredients listed',
        'gluten-free' => 'Gluten-free / coeliac: no gluten cereals listed',
        'egg-free' => 'Eggs not listed',
        'nut-free' => 'Peanuts and tree nuts not listed',
        'soya-free' => 'Soya not listed',
        'sesame-free' => 'Sesame not listed',
        'vegetarian' => 'Vegetarian',
        'vegan' => 'Vegan',
    ];
}

function recipe_diet_review(array $recipe): string
{
    $review = recipe_review_record($recipe);
    $style = $review['diet'] ?? '';
    if (!in_array($style, ['vegetarian', 'vegan'], true)) return '';
    $incompatible = ['fish', 'crustaceans', 'molluscs'];
    if ($style === 'vegan') array_push($incompatible, 'milk', 'egg');
    foreach ($incompatible as $key) {
        if (in_array($review['states'][$key] ?? '', ['contains', 'check'], true)) return '';
    }
    return $style;
}

function recipe_matches_diet(array $recipe, array $filters): bool
{
    if (!$filters) return true;
    $review = allergen_review($recipe);
    $style = recipe_diet_review($recipe);
    foreach ($filters as $key) {
        if (!match ($key) {
            'dairy-free' => ($review['milk'] ?? '') === 'not-listed',
            'gluten-free' => ($review['gluten-cereals'] ?? '') === 'not-listed',
            'egg-free' => ($review['egg'] ?? '') === 'not-listed',
            'nut-free' => ($review['peanut'] ?? '') === 'not-listed' && ($review['tree-nuts'] ?? '') === 'not-listed',
            'soya-free' => ($review['soya'] ?? '') === 'not-listed',
            'sesame-free' => ($review['sesame'] ?? '') === 'not-listed',
            'vegetarian' => $style === 'vegetarian' || $style === 'vegan',
            'vegan' => $style === 'vegan',
            default => false,
        }) return false;
    }
    return true;
}

/** A normal edit preserves existing metadata; the fingerprint invalidates changed recipes. */
function allergen_apply_review(array $recipe, array $post): array
{
    if (($post['allergen_review_confirmed'] ?? null) !== '1') return $recipe;
    $states = $post['allergen_states'] ?? [];
    if (!is_array($states)) throw new RuntimeException('Choose valid allergen statuses.');
    $valid = [];
    $labels = allergen_labels();
    $options = allergen_states();
    foreach ($states as $key => $state) {
        if (!isset($labels[$key]) || !is_string($state) || ($state !== '' && !isset($options[$state]))) {
            throw new RuntimeException('Choose valid allergen statuses.');
        }
        if ($state !== '') $valid[$key] = $state;
    }
    $diet = $post['diet_style'] ?? '';
    if (!in_array($diet, ['', 'vegetarian', 'vegan'], true)) throw new RuntimeException('Choose a valid dietary review.');
    $hash = allergen_fingerprint($recipe);
    if ($hash === null) throw new RuntimeException('Add the full ingredients and method before recording an allergen review.');
    $recipe['allergen_review'] = ['fingerprint' => $hash, 'states' => $valid, 'diet' => $diet];
    return $recipe;
}

// Free-text narrowing is not a review and never changes the reviewed-allergen result.
function ingredient_search_words(string $text): string
{
    return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($text)) ?? '');
}

function ingredient_text_filters(string $text): array
{
    if ($text === '') return [];
    $terms = array_map('ingredient_search_words', explode(',', $text));
    return array_values(array_unique(array_filter($terms, static fn($term) => $term !== '')));
}

function recipe_mentions_excluded_ingredient(array $recipe, array $terms): bool
{
    if (!$terms) return false;
    $lines = array_merge(
        [(string) ($recipe['title'] ?? ''), (string) ($recipe['summary'] ?? ''), (string) ($recipe['notes'] ?? '')],
        $recipe['ingredients'] ?? [],
        $recipe['method'] ?? []
    );
    $lines = array_map(static fn($line) => ' ' . ingredient_search_words((string) $line) . ' ', $lines);
    foreach ($terms as $term) {
        // Match words and common plurals, not short substrings (pea must not match peanut).
        $forms = [$term, $term . 's', $term . 'es'];
        if (str_ends_with($term, 'ies')) $forms[] = substr($term, 0, -3) . 'y';
        if (str_ends_with($term, 'y')) $forms[] = substr($term, 0, -1) . 'ies';
        if (preg_match('/(?:ches|shes|ses|xes|zes|oes)$/u', $term)) $forms[] = substr($term, 0, -2);
        if (str_ends_with($term, 's') && !str_ends_with($term, 'ss') && mb_strlen($term) > 2) $forms[] = substr($term, 0, -1);
        foreach ($lines as $words) {
            foreach ($forms as $form) {
                if (str_contains($words, ' ' . $form . ' ')) return true;
            }
        }
    }
    return false;
}
