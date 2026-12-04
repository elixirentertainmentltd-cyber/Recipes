<?php
require __DIR__ . '/lib.php';
require_once __DIR__ . '/allergens.php';

header('Referrer-Policy: same-origin');
// Ingredient names are kept in the current session, not in result or pagination URLs.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $token = $_POST['csrf'] ?? null;
    if (!is_string($token) || !valid_csrf($token)) {
        http_response_code(403);
        exit('This recipe finder page expired. Go back, reload it and try again.');
    }
    $sessionTerms = $_SESSION['recipe_exclusions'] ?? [];
    $remove = $_POST['remove_ingredient'] ?? null;
    $action = is_string($remove) ? 'remove' : ($_POST['finder_action'] ?? 'find');
    $rawIngredient = $_POST['ingredient'] ?? '';
    if ($action === 'clear-finder') {
        unset($_SESSION['recipe_exclusions']);
        header('Location: /#recipes', true, 303);
        exit;
    }
    if ($action === 'clear-ingredients') $sessionTerms = [];
    if ($action === 'add' || ($action === 'find' && $rawIngredient !== '')) {
        if (!is_string($rawIngredient) || mb_strlen(trim($rawIngredient)) > 100 || count(ingredient_text_filters(trim($rawIngredient))) !== 1 || str_contains($rawIngredient, ',')) {
            $_SESSION['recipe_exclusion_notice'] = 'Enter one ingredient name at a time, then select Add.';
        } else {
            $key = ingredient_search_words($rawIngredient);
            $sessionTerms[$key] ??= trim($rawIngredient);
        }
    }
    if (is_string($remove)) unset($sessionTerms[$remove]);
    $_SESSION['recipe_exclusions'] = $sessionTerms;
    $next = [];
    foreach (['q', 'browse', 'time', 'sort'] as $name) {
        if (is_string($_POST[$name] ?? null) && $_POST[$name] !== '') $next[$name] = mb_substr($_POST[$name], 0, 120);
    }
    if ($action === 'quick-dinner' || $action === 'quick-lunch') $next['browse'] = $action === 'quick-dinner' ? 'category:Dinner' : 'category:Lunch';
    if ($action === 'quick-30') $next['time'] = '30';
    foreach (['avoid' => allergen_labels(), 'diet' => dietary_filters()] as $name => $options) {
        $posted = $_POST[$name] ?? [];
        if (is_array($posted)) {
            $selected = array_values(array_intersect(array_keys($options), array_filter($posted, 'is_string')));
            if ($selected) $next[$name] = $selected;
        }
    }
    if ($sessionTerms || isset($_SESSION['recipe_exclusion_notice'])) $next['use_exclusions'] = '1';
    // Focus the next entry after Add, but send Find to the results.
    $anchor = $action === 'add' || is_string($remove) || $action === 'clear-ingredients' ? 'ingredient-entry' : 'recipe-results';
    if ($anchor === 'ingredient-entry') $next['finder_open'] = '1';
    header('Location: /' . ($next ? '?' . http_build_query($next, '', '&', PHP_QUERY_RFC3986) : '') . '#' . $anchor, true, 303);
    exit;
}
$recipes = load_recipes();
$q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 120) : '';
$browse = is_string($_GET['browse'] ?? null) ? $_GET['browse'] : '';
$browseOptions = recipe_browse_options();
$browseOptions['category'] = recipe_categories($recipes);
$browseLabels = recipe_browse_labels();
$browseValue = '';
if (str_starts_with($browse, 'category:')) {
    $candidate = substr($browse, strlen('category:'));
    if (in_array($candidate, $browseOptions['category'], true)) $browseValue = $candidate;
}
$browse = $browseValue !== '' ? 'category:' . $browseValue : '';
$timeOptions = ['15' => '15 minutes or less', '30' => '30 minutes or less', '60' => '1 hour or less'];
$time = is_string($_GET['time'] ?? null) && isset($timeOptions[$_GET['time']]) ? $_GET['time'] : '';
$sortOptions = ['recommended' => 'Recommended', 'latest' => 'Newest first', 'quickest' => 'Quickest first', 'az' => 'A to Z'];
$sort = is_string($_GET['sort'] ?? null) && isset($sortOptions[$_GET['sort']]) ? $_GET['sort'] : 'recommended';
$labels = allergen_labels();
$rawAvoid = $_GET['avoid'] ?? [];
$invalidAvoid = !is_array($rawAvoid) || count($rawAvoid) > count($labels);
$avoid = [];
if (!$invalidAvoid) foreach ($rawAvoid as $key) {
    if (!is_string($key) || !isset($labels[$key])) {
        $invalidAvoid = true;
        break;
    }
    $avoid[$key] = $key;
}
$avoid = array_values($avoid);
$usingAllergies = $avoid !== [] || $invalidAvoid;
$excludeRaw = $_GET['exclude'] ?? '';
$excludeText = is_string($excludeRaw) ? trim($excludeRaw) : '';
$useSessionTerms = ($_GET['use_exclusions'] ?? '') === '1';
$exclusionList = $useSessionTerms ? ($_SESSION['recipe_exclusions'] ?? []) : [];
$exclusionNotice = $_SESSION['recipe_exclusion_notice'] ?? '';
unset($_SESSION['recipe_exclusion_notice']);
// Old saved text-filter URLs still work. The new form never puts the names in the URL.
$legacyTerms = ingredient_text_filters($excludeText);
$excludeTerms = array_values(array_unique(array_merge(array_map('strval', array_keys($exclusionList)), $legacyTerms)));
$invalidExclude = !is_string($excludeRaw) || ($excludeText !== '' && !$legacyTerms);
$usingTextExclusions = $excludeTerms !== [] || $invalidExclude;
$dietOptions = dietary_filters();
$rawDiets = $_GET['diet'] ?? [];
$invalidDiet = !is_array($rawDiets) || count($rawDiets) > count($dietOptions);
$diets = [];
if (!$invalidDiet) foreach ($rawDiets as $code) {
    if (!is_string($code) || !isset($dietOptions[$code])) {
        $invalidDiet = true;
        break;
    }
    $diets[$code] = $code;
}
$diets = array_values($diets);
$usingDiet = $diets !== [] || $invalidDiet;
$refined = $q !== '' || $browse !== '' || $time !== '' || $sort !== 'recommended' || $usingAllergies || $usingTextExclusions || $usingDiet;
$terms = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
usort($recipes, static fn($a, $b) => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));
$basic = array_values(array_filter($recipes, static function (array $recipe) use ($terms, $browseValue, $time): bool {
    if ($browseValue !== '' && strcasecmp((string) ($recipe['category'] ?? ''), $browseValue) !== 0) return false;
    if ($time !== '' && (total_time($recipe) < 1 || total_time($recipe) > (int) $time)) return false;
    if (!$terms) return true;
    $haystack = implode(' ', [
        (string) ($recipe['title'] ?? ''), (string) ($recipe['summary'] ?? ''),
        (string) ($recipe['category'] ?? ''), implode(' ', $recipe['ingredients'] ?? []),
    ]);
    foreach ($terms as $term) {
        if (mb_stripos($haystack, $term) === false) return false;
    }
    return true;
}));
$filtered = $invalidAvoid || $invalidExclude || $invalidDiet ? [] : array_values(array_filter($basic,
    static fn($r) => allergen_matches($r, $avoid) && recipe_matches_diet($r, $diets) && !recipe_mentions_excluded_ingredient($r, $excludeTerms)
));
if ($sort === 'recommended') {
    $picks = array_flip(['garlic-rosemary-chicken-thigh-traybake', 'lemony-chickpea-and-spinach-sweet-potatoes',
        'smoky-chicken-and-sweetcorn-fajita-rice-bowls', 'green-lentil-carrot-and-cumin-salad',
        'smoky-butter-bean-jacket-potatoes', 'air-fryer-smoky-paprika-chicken-thighs']);
    $kind = static function (array $r) use ($picks): array {
        $slug = $r['slug'] ?? '';
        if (isset($picks[$slug])) return [0, $picks[$slug]];
        $category = mb_strtolower((string) ($r['category'] ?? ''));
        return [in_array($category, ['dinner', 'lunch', 'main course', 'one-pot', 'curry', 'slow cooker', 'pasta', 'pie', 'air fryer'], true) ? 1
            : (in_array($category, ['drinks', 'side dish'], true) ? 3 : 2), 0];
    };
    usort($filtered, static fn($a, $b) => $kind($a) <=> $kind($b));
} elseif ($sort === 'quickest') {
    usort($filtered, static fn($a, $b) => (total_time($a) ?: PHP_INT_MAX) <=> (total_time($b) ?: PHP_INT_MAX));
} elseif ($sort === 'az') {
    usort($filtered, static fn($a, $b) => strnatcasecmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? '')));
}
$resultCount = count($filtered);
$perPage = 24;
$pageCount = max(1, (int) ceil($resultCount / $perPage));
$requestedPage = is_string($_GET['page'] ?? null) ? filter_var($_GET['page'], FILTER_VALIDATE_INT) : false;
$page = max(1, min($pageCount, $requestedPage ?: 1));
$visibleRecipes = array_slice($filtered, ($page - 1) * $perPage, $perPage);
$featured = $filtered[0] ?? null;
$pageLink = static function (int $n) use ($q, $browse, $time, $sort, $avoid, $excludeText, $diets, $useSessionTerms): string {
    $params = array_filter(['q' => $q, 'browse' => $browse, 'time' => $time,
        'sort' => $sort === 'recommended' ? '' : $sort, 'avoid' => $avoid, 'diet' => $diets, 'exclude' => $excludeText, 'use_exclusions' => $useSessionTerms ? '1' : '', 'page' => $n > 1 ? $n : null],
        static fn($v) => $v !== '' && $v !== [] && $v !== null);
    return '/' . ($params ? '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986) : '') . '#recipes';
};
$siteName = (string) (config()['site_name'] ?? 'Elixir Recipes');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Elixir Recipes. Good food, brighter days. Find recipes by ingredient, dish type or cooking time, and read recipe allergen notes.">
  <meta name="theme-color" content="#070707">
  <title><?= h($siteName) ?> | You Batter Believe It</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/styles.css?v=8-recipe-library">
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<div class="scroll-progress" aria-hidden="true"></div>
<?php require __DIR__ . '/site-header.php'; ?>

<main id="main-content">
  <section class="hero shell">
    <div class="hero-copy reveal">
      <p class="eyebrow"><span></span> Good food. Brighter days.</p>
      <h1>You batter <span class="rainbow-text">believe it.</span></h1>
      <p class="hero-lead">A colourful corner for recipes worth making again. Search by ingredient, find a quick tea, or check written allergen information before you cook.</p>
      <div class="hero-actions">
        <a class="button button-primary" href="#recipes">Find a recipe <span aria-hidden="true">↓</span></a>
        <a class="text-link" href="#allergy-filters">Allergy options <span aria-hidden="true">→</span></a>
      </div>
      <ul class="hero-principles">
        <li><a href="/?browse=category%3ADinner#recipes">Dinner</a></li>
        <li><a href="/?browse=category%3ABaking#recipes">Baking</a></li>
        <li><a href="/?browse=category%3ADessert#recipes">Desserts</a></li>
        <li><a href="/?browse=category%3ABreakfast#recipes">Breakfast</a></li>
      </ul>
    </div>
    <div class="hero-stage reveal">
      <?php if ($featured): ?>
      <a class="featured-recipe" href="<?= h(recipe_url($featured)) ?>">
        <div class="featured-media"><?php if (!empty($featured['image'])): ?><img src="<?= h($featured['image']) ?>" alt="<?= h($featured['title'] ?? '') ?>" fetchpriority="high"><?php else: ?><div class="recipe-placeholder"><span aria-hidden="true">✦</span><p>Something good is cooking.</p></div><?php endif; ?></div>
        <div class="featured-copy"><p class="card-kicker"><?= $usingAllergies ? 'From your filtered results' : 'From the recipe book' ?></p><h2><?= h($featured['title'] ?? '') ?></h2><p><?= total_time($featured) ?> min · <?= h($featured['category'] ?? 'Recipe') ?></p><span class="text-link">Make this <span aria-hidden="true">↗</span></span></div>
      </a>
      <?php else: ?>
      <div class="recipe-book-cover"><p class="card-kicker">The Elixir recipe book</p><img src="/assets/elixir-recipes-logo.webp" alt="You Batter Believe It, Elixir Recipes" width="220" height="110"><p>Everyday favourites.<br>A little kitchen magic.</p><a class="text-link" href="#browse">Find your next favourite <span aria-hidden="true">↓</span></a></div>
      <?php endif; ?>
    </div>
  </section>

  <section class="statement-band" id="about">
    <div class="shell statement-layout reveal">
      <p class="section-number">01 / The recipe book</p>
      <div>
        <h2>Food should feel <span class="rainbow-text">fun to make.</span></h2>
        <p>This is the Elixir recipe book. No clutter, no life story before the ingredients, just good food, clear steps and a much easier way to browse what you fancy.</p>
      </div>
    </div>
  </section>

  <section class="recipe-library-band" id="recipes"><div class="recipes-section shell" id="recipe-results" tabindex="-1">
    <div class="section-intro reveal" id="browse">
      <p class="section-number">The recipe book</p>
      <h2>Find your next recipe</h2>
    </div>

    <div class="recipe-library-tools">
      <div class="meal-shortcuts" role="group" aria-label="Quick recipe searches">
        <button type="submit" form="recipe-finder" name="finder_action" value="quick-dinner" <?= $browseValue === 'Dinner' ? 'aria-pressed="true"' : 'aria-pressed="false"' ?>>Dinner</button>
        <button type="submit" form="recipe-finder" name="finder_action" value="quick-lunch" <?= $browseValue === 'Lunch' ? 'aria-pressed="true"' : 'aria-pressed="false"' ?>>Lunch</button>
        <button type="submit" form="recipe-finder" name="finder_action" value="quick-30" <?= $time === '30' ? 'aria-pressed="true"' : 'aria-pressed="false"' ?>>30 min or less</button>
      </div>
      <?php if ($refined || $page > 1): ?><button type="submit" form="recipe-finder" name="finder_action" value="clear-finder" class="quiet-clear">Clear filters</button><?php endif; ?>
    </div>
    <details class="finder-drawer" id="finder-drawer" <?= ($_GET['finder_open'] ?? '') === '1' ? 'open' : '' ?>>
      <summary><span>Search &amp; filters<?php $selectedCount = count($diets) + count($avoid) + count($excludeTerms); if ($selectedCount): ?> <span class="selected-filters-count"><?= $selectedCount ?></span><?php endif; ?></span><span class="finder-drawer-icon" aria-hidden="true"></span></summary>
    <form class="recipe-filters" method="post" action="/#recipes" id="recipe-finder">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <button hidden type="submit" name="finder_action" value="find">Submit recipe search</button>

      <label class="search-field"><span>Search recipes</span><input type="search" name="q" data-finder-search maxlength="120" value="<?= h($q) ?>" placeholder="Try chicken traybake or chickpeas"></label>
      <label><span>Dish type</span><select name="browse"><option value="">Any dish type</option><?php foreach ($browseOptions['category'] as $item): $value = 'category:' . $item; ?><option value="<?= h($value) ?>" <?= $browse === $value ? 'selected' : '' ?>><?= h($item) ?></option><?php endforeach; ?></select></label>
      <label><span>Total time</span><select name="time"><option value="">Any time</option><?php foreach ($timeOptions as $v => $label): ?><option value="<?= h((string)$v) ?>" <?= $time === (string)$v ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
      <label><span>Sort by</span><select name="sort"><?php foreach ($sortOptions as $v => $label): ?><option value="<?= h($v) ?>" <?= $sort === $v ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
      <div class="diet-quick" id="dietary-filters">
        <fieldset aria-describedby="diet-help"><legend>Eating style</legend><div class="diet-pills">
          <?php foreach (['vegetarian' => 'Vegetarian', 'vegan' => 'Vegan'] as $code => $label): ?>
            <label class="diet-pill"><input type="checkbox" name="diet[]" value="<?= h($code) ?>" <?= in_array($code, $diets, true) ? 'checked' : '' ?>><span><?= h($label) ?></span></label>
          <?php endforeach; ?>
        </div></fieldset>
        <fieldset aria-describedby="diet-help"><legend>Leave out</legend><div class="diet-pills">
          <?php foreach (['dairy-free' => 'Milk', 'gluten-free' => 'Gluten', 'egg-free' => 'Eggs', 'nut-free' => 'Nuts'] as $code => $label): ?>
            <label class="diet-pill"><input type="checkbox" name="diet[]" value="<?= h($code) ?>" aria-label="<?= h($dietOptions[$code]) ?>" <?= in_array($code, $diets, true) ? 'checked' : '' ?>><span><?= h($label) ?></span></label>
          <?php endforeach; ?>
        </div></fieldset>
        <p id="diet-help">Based on the recipe’s ingredient list. Check labels and cross-contact for allergies or coeliac disease.</p>
      </div>
      <details class="allergy-filters" id="allergy-filters" <?= $usingAllergies || $usingTextExclusions || $useSessionTerms || in_array('soya-free', $diets, true) || in_array('sesame-free', $diets, true) ? 'open' : '' ?>>
        <summary>More ingredients to avoid<?= $avoid ? ' (' . count($avoid) . ' selected)' : '' ?></summary>
        <p id="allergy-help">Only reviewed recipes with none of your selected ingredients listed are shown. This is not a free-from guarantee.</p>
        <div class="diet-pills extra-diet">
          <?php foreach (['soya-free' => 'Soya', 'sesame-free' => 'Sesame'] as $code => $label): ?>
            <label class="diet-pill"><input type="checkbox" name="diet[]" value="<?= h($code) ?>" aria-label="<?= h($dietOptions[$code]) ?>" <?= in_array($code, $diets, true) ? 'checked' : '' ?>><span><?= h($label) ?></span></label>
          <?php endforeach; ?>
        </div>
        <?php foreach (allergen_groups() as $group => $items): ?><fieldset aria-describedby="allergy-help"><legend><?= h($group) ?></legend><div class="allergen-checkboxes">
          <?php foreach ($items as $code => $label): ?><label class="allergen-tick"><input type="checkbox" name="avoid[]" value="<?= h($code) ?>" <?= in_array($code, $avoid, true) ? 'checked' : '' ?>><span><?= h($label) ?></span></label><?php endforeach; ?>
        </div></fieldset><?php endforeach; ?>
        <fieldset aria-describedby="text-exclusion-help"><legend>Other ingredients</legend>
          <div class="ingredient-entry">
            <label><span>Hide recipes that mention</span><input id="ingredient-entry" type="text" name="ingredient" autocomplete="off" maxlength="100" placeholder="e.g. mushrooms" aria-describedby="text-exclusion-help<?= $exclusionNotice ? ' exclusion-error' : '' ?>"></label>
            <button type="submit" name="finder_action" value="add" class="button button-ghost">Add ingredient</button>
          </div>
          <p id="text-exclusion-help">Add one ingredient at a time. This checks only the recipe’s wording, not what’s inside sauces or packaged foods. It is not an allergy check.</p>
          <?php if ($exclusionNotice): ?><p id="exclusion-error" role="alert"><?= h($exclusionNotice) ?></p><?php endif; ?>
          <?php if ($exclusionList): ?><ul class="ingredient-pills" aria-label="Ingredients hidden from results">
            <?php foreach ($exclusionList as $key => $name): ?><li><button type="submit" name="remove_ingredient" value="<?= h((string) $key) ?>" aria-label="Remove <?= h($name) ?>"><?= h($name) ?> <span aria-hidden="true">×</span></button></li><?php endforeach; ?>
          </ul><button type="submit" name="finder_action" value="clear-ingredients" class="ingredient-clear">Clear ingredients</button><?php endif; ?>
        </fieldset>
      </details>
      <div class="recipe-finder-actions"><button class="button button-primary" type="submit" name="finder_action" value="find">Find recipes</button>
      <?php if ($refined || $page > 1): ?><button type="submit" name="finder_action" value="clear-finder" class="button button-ghost">Clear filters</button><?php endif; ?></div>
    </form>
    </details>

    <?php if ($usingAllergies): ?><p class="filter-notice"><?= $invalidAvoid ? 'An ingredient filter was not recognised. No recipes are shown until it is corrected.' : 'Showing written recipe matches only for: ' . h(implode(', ', array_map(static fn($x) => $labels[$x], $avoid))) . '. Check product labels and preparation each time.' ?></p><?php endif; ?>
    <?php if ($usingTextExclusions): ?><p class="filter-notice"><?= $invalidExclude ? 'An ingredient filter was not recognised. No recipes are shown until it is corrected.' : 'Text filter active. Not an allergy check.' ?></p><?php endif; ?>
    <?php if ($invalidDiet): ?><p class="filter-notice">A dietary filter was not recognised. Clear filters and try again.</p><?php endif; ?>
    <?php if (in_array('gluten-free', $diets, true)): ?><p class="filter-notice">For coeliac disease, check labels, use only oats labelled gluten free if you eat oats, and avoid cross-contact during preparation. <a href="https://www.coeliac.org.uk/living-with-coeliac-disease/food-and-drink/cooking-at-home/back-to-basics/">Coeliac UK guidance</a>.</p><?php endif; ?>
    <p class="results-count" role="status"><?= number_format($resultCount) ?> recipe<?= $resultCount === 1 ? '' : 's' ?><?= $refined ? ' found' : ' in the recipe book' ?><?= $pageCount > 1 ? ' · Page ' . $page . ' of ' . $pageCount : '' ?></p>
    <?php if (!$resultCount): ?>
      <div class="empty-state reveal"><span aria-hidden="true">🍳</span><h3><?= ($usingAllergies || $usingDiet) ? 'No reviewed matches for these choices.' : 'No recipes found yet.' ?></h3><p><?= ($usingAllergies || $usingDiet) ? 'Nothing reviewed matches all these choices. Try another dish type or cooking time without changing the ingredients you need to avoid.' : ($recipes ? 'Try a different search or clear your filters to explore the recipe book.' : 'The recipe book is getting started. Check back soon for something delicious.') ?></p><?php if ($recipes): ?><button form="recipe-finder" type="submit" name="finder_action" value="clear-finder" class="button button-primary">Clear filters</button><?php elseif (is_admin()): ?><a class="button button-primary" href="/admin.php">Add a recipe</a><?php endif; ?></div>
    <?php else: ?>
      <div class="recipe-grid">
      <?php foreach ($visibleRecipes as $recipe): ?>
        <article class="recipe-card">
          <?php if (!empty($recipe['image'])): ?>
            <a class="recipe-card-media" href="<?= h(recipe_url($recipe)) ?>" tabindex="-1" aria-hidden="true"><img src="<?= h($recipe['image']) ?>" alt="" loading="lazy"></a>
          <?php endif; ?>
          <div class="recipe-card-body">
            <p class="recipe-card-meta"><span class="recipe-kind"><?= h($recipe['category'] ?? 'Recipe') ?></span><span><?= total_time($recipe) ?> min · <?= h((string) ($recipe['servings'] ?? '')) ?> servings</span></p>
            <h3><a href="<?= h(recipe_url($recipe)) ?>"><?= h($recipe['title'] ?? '') ?></a></h3>
            <?php if (!empty($recipe['summary'])): ?><p class="recipe-blurb"><?= h($recipe['summary']) ?></p><?php endif; ?>
            <?php $review = allergen_review($recipe); $diet = recipe_diet_review($recipe); ?>
            <div class="recipe-card-foot">
              <div class="recipe-card-badges">
                <?php if ($diet !== ''): ?><span class="recipe-diet-tag"><?= h(ucfirst($diet)) ?></span><?php endif; ?>
                <?php if ($review): ?><span class="recipe-reviewed-tag">Ingredients reviewed</span><?php endif; ?>
                <?php if (is_admin()): ?><a class="recipe-edit-link" href="/admin.php?edit=<?= h($recipe['id'] ?? '') ?>">Edit</a><?php endif; ?>
              </div>
              <a class="recipe-card-open" href="<?= h(recipe_url($recipe)) ?>" aria-label="View recipe: <?= h($recipe['title'] ?? '') ?>"><span aria-hidden="true">→</span></a>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
      </div>
      <?php if ($pageCount > 1): ?><nav class="recipe-pages" aria-label="Recipe result pages">
        <?php if ($page > 1): ?><a class="button button-ghost" href="<?= h($pageLink($page - 1)) ?>" rel="prev">Previous</a><?php endif; ?>
        <?php $numbers = array_unique([1, max(1, $page - 1), $page, min($pageCount, $page + 1), $pageCount]); $previous = 0; ?>
        <?php foreach ($numbers as $n): ?><?php if ($previous > 0 && $n > $previous + 1): ?><span aria-hidden="true">…</span><?php endif; ?><?php if ($n === $page): ?><span aria-current="page" aria-label="Page <?= $n ?>, current page"><?= $n ?></span><?php else: ?><a aria-label="Page <?= $n ?>" href="<?= h($pageLink($n)) ?>"><?= $n ?></a><?php endif; ?><?php $previous = $n; endforeach; ?>
        <?php if ($page < $pageCount): ?><a class="button button-primary" href="<?= h($pageLink($page + 1)) ?>" rel="next">Next</a><?php endif; ?>
      </nav><?php endif; ?>
    <?php endif; ?>
  </div></section>

  <section class="mascot-intro shell" aria-labelledby="batterex-title"><img src="/assets/batterex.webp" alt="Batterex holding a mixing bowl and whisk" width="600" height="681" loading="lazy"><div><p class="section-number">A little kitchen company</p><h2 id="batterex-title">Meet <span class="rainbow-text">Batterex.</span></h2><p>The mascot of You Batter Believe It. With a mixing bowl, a whisk and a splash of colour, Batterex brings the fun of making something to the Elixir recipe book.</p><a class="text-link" href="#recipes">Back to the recipe book <span aria-hidden="true">↑</span></a></div></section>

  <section class="cta-band">
    <div class="shell cta-layout reveal"><div><p class="section-number">03 / Keep cooking</p><h2>Got another favourite?</h2><p>Add it to the Elixir recipe book, choose its dish type, then it is instantly ready to browse.</p></div><a class="button button-light" href="/admin.php">Add a recipe <span aria-hidden="true">↗</span></a></div>
  </section>
</main>

<?php require __DIR__ . '/site-footer.php'; ?>
<script src="/script.js?v=6-recipe-library"></script>
</body>
</html>


