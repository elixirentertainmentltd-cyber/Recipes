<?php
require __DIR__ . '/lib.php';
require_once __DIR__ . '/allergens.php';

$slug = is_string($_GET['slug'] ?? null) ? trim($_GET['slug']) : '';
header('Referrer-Policy: same-origin');
$recipe = recipe_by_slug($slug);
if (!$recipe) {
    http_response_code(404);
}
$siteName = (string) (config()['site_name'] ?? 'Elixir Recipes');

$ingredientLines = $recipe['ingredients'] ?? [];
$allergenLabels = allergen_labels();
$review = $recipe ? allergen_review($recipe) : [];
$diet = $recipe ? recipe_diet_review($recipe) : '';
$recipeSchema = null;
$isIngredientHeading = static function (array $ingredients, int $index): bool {
    $line = trim((string) ($ingredients[$index] ?? ''));
    if ($line === '') {
        return false;
    }

    if (str_starts_with($line, '## ')) {
        return true;
    }

    if (str_ends_with($line, ':')) {
        return true;
    }

    // Short seasonings are ingredients even when followed by a quantified line.
    if (preg_match('/^(?:(?:sea |kosher |table )?salt(?: and (?:ground |freshly ground )?(?:black |white )?pepper)?|(?:ground |freshly ground )?(?:black |white )?pepper)$/iD', $line)) {
        return false;
    }

    if (mb_strlen($line) > 55 || preg_match('/[\d¼½¾⅐⅑⅒⅓⅔⅕⅖⅗⅘⅙⅚⅛⅜⅝⅞]/u', $line)) {
        return false;
    }

    if (preg_match('/\b(pinch|handful|few|zest|juice|clove|cloves|sprig|sprigs|slice|slices|can|tin|pack|bunch|dash|drizzle|to taste|optional)\b/i', $line)) {
        return false;
    }

    $next = trim((string) ($ingredients[$index + 1] ?? ''));
    return $next !== '' && preg_match('/^[\d¼½¾⅓⅔⅛⅜⅝⅞]/u', $next) === 1;
};
if ($recipe) {
    $schemaIngredients = [];
    foreach ($ingredientLines as $i => $line) {
        if (!$isIngredientHeading($ingredientLines, $i)) $schemaIngredients[] = (string) $line;
    }
    $recipeSchema = [
        '@context' => 'https://schema.org', '@type' => 'Recipe',
        'name' => $recipe['title'],
        'description' => $recipe['summary'] ?? '',
        'recipeCategory' => $recipe['category'] ?? '',
        'recipeIngredient' => $schemaIngredients,
        'recipeInstructions' => array_map(static fn($step) => ['@type' => 'HowToStep', 'text' => $step], $recipe['method'] ?? []),
        'recipeYield' => (string) ($recipe['servings'] ?? ''),
        'prepTime' => 'PT' . max(0, (int) ($recipe['prep_minutes'] ?? 0)) . 'M',
        'cookTime' => 'PT' . max(0, (int) ($recipe['cook_minutes'] ?? 0)) . 'M',
        'totalTime' => 'PT' . total_time($recipe) . 'M',
        'url' => 'https://youbatterbelieveit.co.uk' . recipe_url($recipe),
    ];
    $pdfAllergens = [];
    foreach (allergen_states() as $state => $heading) {
        $names = array_keys(array_filter($review, static fn($value) => $value === $state));
        if ($names) $pdfAllergens[$heading] = implode(', ', array_map(static fn($name) => $allergenLabels[$name], $names));
    }
    if ($review && ($unknown = array_diff_key($allergenLabels, $review))) {
        $pdfAllergens['Not reviewed'] = implode(', ', $unknown);
    }
    $recipePdf = [
        'title' => (string) ($recipe['title'] ?? ''),
        'summary' => (string) ($recipe['summary'] ?? ''),
        'category' => (string) ($recipe['category'] ?? 'Recipe'),
        'ingredients' => array_map(static fn($i) => [
            'text' => $isIngredientHeading($ingredientLines, $i)
                ? rtrim(preg_replace('/^##\s*/', '', trim((string) $ingredientLines[$i])), ':')
                : (string) $ingredientLines[$i],
            'heading' => $isIngredientHeading($ingredientLines, $i),
        ], array_keys($ingredientLines)),
        'method' => array_values($recipe['method'] ?? []),
        'notes' => (string) ($recipe['notes'] ?? ''),
        'prep' => (int) ($recipe['prep_minutes'] ?? 0),
        'cook' => (int) ($recipe['cook_minutes'] ?? 0),
        'total' => total_time($recipe),
        'serves' => (string) ($recipe['servings'] ?? ''),
        'allergens' => (object) $pdfAllergens,
        'reviewed' => (bool) $review,
        'url' => $recipeSchema['url'],
    ];
    if (!empty($recipe['image'])) {
        $image = (string) $recipe['image'];
        if (str_starts_with($image, '/') && !str_starts_with($image, '//')) $recipeSchema['image'] = 'https://youbatterbelieveit.co.uk' . $image;
        elseif (str_starts_with($image, 'https://')) $recipeSchema['image'] = $image;
    }
}

?>
<!doctype html>
<html lang="en-GB">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#0d241e">
<title><?= $recipe ? h($recipe['title'] ?? '') . ' | ' . h($siteName) : 'Recipe not found | ' . h($siteName) ?></title>
<meta name="description" content="<?= h($recipe['summary'] ?? 'Recipe from Elixir Recipes') ?>">
<link rel="icon" href="/assets/batterex.webp" type="image/webp">
<link rel="preload" href="/assets/fonts/fraunces-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/styles.css?v=20261213-kitchen">
<?php if ($recipeSchema): ?><link rel="canonical" href="<?= h($recipeSchema['url']) ?>"><script type="application/ld+json"><?= json_encode($recipeSchema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?></script><?php endif; ?>
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a><div class="scroll-progress" aria-hidden="true"></div>
<?php require __DIR__ . '/site-header.php'; ?>
<main id="main-content">
<?php if (!$recipe): ?>
<section class="not-found shell"><p class="eyebrow"><span></span> 404 / Missing recipe</p><h1>Recipe not found</h1><p>That recipe does not exist, or it has been removed.</p><a class="button button-primary" href="/">Back to recipes</a></section>
<?php else: ?>
<article class="recipe-page">
<div class="shell return"><a href="/#recipes">← Recipe book</a></div>
<header class="print-brand-header shell"><img src="/assets/elixir-recipes-logo.webp" alt="You Batter Believe It, Elixir Recipes" width="220" height="110"></header>
<section class="recipe-hero shell">
<div class="recipe-hero-copy reveal"><p class="eyebrow"><span></span> <?= h($recipe['category'] ?? 'Recipe') ?></p><h1><?= h($recipe['title'] ?? '') ?></h1><p class="hero-lead"><?= h($recipe['summary'] ?? '') ?></p><?php if (is_admin()): ?><div class="hero-actions"><a class="button button-primary" href="/admin.php?edit=<?= h($recipe['id'] ?? '') ?>">Edit this recipe</a><a class="button button-ghost" href="/admin.php">Manage all recipes</a></div><?php endif; ?><div class="hero-actions recipe-tools"><?php save_control($recipe); ?><button type="button" class="button button-primary" data-recipe-pdf hidden>Download PDF <span aria-hidden="true">↓</span></button><a class="button button-primary" href="#ingredients">Jump to ingredients <span aria-hidden="true">↓</span></a><a class="button button-ghost" href="#method">Method</a><a class="button button-ghost" href="#allergen-info">Allergens</a><button type="button" class="button button-ghost" data-cook-mode aria-pressed="false" hidden>Cook mode</button><button class="button button-ghost print-recipe" type="button" hidden>Print recipe</button></div><p class="recipe-pdf-status" role="status" data-recipe-pdf-status hidden></p><div class="recipe-meta"><div><span>Prep</span><strong><?= (int) ($recipe['prep_minutes'] ?? 0) ?> min</strong></div><div><span>Cook</span><strong><?= (int) ($recipe['cook_minutes'] ?? 0) ?> min</strong></div><div><span>Total</span><strong><?= total_time($recipe) ?> min</strong></div><div><span>Serves</span><strong><?= h((string) ($recipe['servings'] ?? '')) ?></strong></div></div></div>
<div class="recipe-hero-image reveal"><?php if (!empty($recipe['image'])): ?><img src="<?= h($recipe['image']) ?>" alt="<?= h($recipe['title'] ?? '') ?>"><?php else: ?><?php kitchen_art($recipe); ?><?php endif; ?></div>
</section>
<section id="allergen-info" class="recipe-allergens shell" aria-labelledby="allergen-heading">
  <div class="allergen-card">
    <p class="section-number">Before you cook</p><h2 id="allergen-heading">Allergen information</h2>
    <?php if (!$review): ?><p><strong>Not yet reviewed.</strong> Ingredient information has not been checked for allergens. Do not rely on this page to decide if the recipe is suitable for an allergy.</p>
    <?php else: ?>
      <p>These notes describe the <strong>listed recipe ingredients</strong>. They are not a free-from guarantee.</p>
      <dl class="allergen-results">
      <?php foreach (allergen_states() as $state => $heading): $items = array_keys(array_filter($review, static fn($v) => $v === $state)); if (!$items) continue; ?>
        <div><dt><?= h($heading) ?></dt><dd><?= h(implode(', ', array_map(static fn($key) => $allergenLabels[$key], $items))) ?></dd></div>
      <?php endforeach; ?>
      <?php $unknown = array_diff_key($allergenLabels, $review); if ($unknown): ?><div><dt>Not reviewed</dt><dd><?= h(implode(', ', $unknown)) ?></dd></div><?php endif; ?>
      </dl>
    <?php endif; ?>
    <?php if ($diet !== ''): ?><p><strong><?= h(ucfirst($diet)) ?></strong>. Check the labels of any substitutions and packaged ingredients.</p><?php endif; ?>
    <p>Check every product’s full ingredient list and “may contain” warnings each time. Brand changes, optional ingredients, substitutions and shared utensils or surfaces can introduce allergens. If you cannot confirm an ingredient is suitable, do not use it.</p>
    <a class="allergen-source" href="https://www.food.gov.uk/our-work/food-allergy-and-intolerance">Food Standards Agency: food allergy and intolerance</a>
  </div>
</section>
<section class="recipe-content shell">
<section class="ingredients-card reveal" id="ingredients" aria-label="Ingredients"><p class="section-number">Ingredients</p><h2>What you need</h2><div class="checklist-tools" hidden><span data-ingredient-status role="status"></span><button class="ingredient-copy" type="button" hidden>Copy ingredients</button><button class="ingredient-reset" type="button" hidden>Reset checklist</button></div><ul><?php foreach ($ingredientLines as $ingredientIndex => $ingredient): ?><?php if ($isIngredientHeading($ingredientLines, $ingredientIndex)): ?><?php $heading = preg_replace('/^##\s*/', '', trim((string) $ingredient)); ?><li style="padding:24px 0 8px;border-bottom:0"><strong style="font-family:Manrope,sans-serif;font-size:1.08rem;letter-spacing:-.02em"><?= h(rtrim((string) $heading, ':')) ?></strong></li><?php else: ?><li><label class="ingredient-check"><input type="checkbox"><span><?= h($ingredient) ?></span></label></li><?php endif; ?><?php endforeach; ?></ul></section>
<div class="method-card reveal" id="method"><p class="section-number">Method</p><h2>How to make it</h2><div class="cook-controls" hidden><p data-cook-status role="status"></p><div><button class="button button-ghost" type="button" data-cook-prev>Previous step</button><button class="button button-primary" type="button" data-cook-next>Next step</button><button class="button button-ghost" type="button" data-cook-exit>Show all steps</button></div></div><ol><?php foreach (($recipe['method'] ?? []) as $step): ?><li><span><?= h(str_pad((string) (($loopIndex ?? 0) + 1), 2, '0', STR_PAD_LEFT)) ?></span><p><?= h($step) ?></p></li><?php $loopIndex = ($loopIndex ?? 0) + 1; endforeach; ?></ol><?php if (!empty($recipe['notes'])): ?><div class="cook-note"><strong>Cook's note</strong><p><?= nl2br(h($recipe['notes'])) ?></p></div><?php endif; ?></div>
</section>
<footer class="print-brand-footer shell"><p>You Batter Believe It by We Are Elixir</p><p>Find more at <a href="https://youbatterbelieveit.co.uk/">https://youbatterbelieveit.co.uk/</a></p></footer>
</article>
<script type="application/json" id="recipe-pdf-data"><?= json_encode($recipePdf, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<script src="/assets/recipe-pdf/download.js?v=2" defer></script>
<?php endif; ?>
</main>
<?php require __DIR__ . '/site-footer.php'; ?><script src="/script.js?v=20261213-kitchen"></script>
</body></html>


