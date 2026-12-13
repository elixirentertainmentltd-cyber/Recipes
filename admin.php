<?php
require __DIR__ . '/lib.php';
require_once __DIR__ . '/allergens.php';
require __DIR__ . '/import-lib.php';

$message = '';
$error = '';

if (isset($_GET['logout'])) {
    logout_admin();
    header('Location: /admin.php');
    exit;
}

if (!is_admin() && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    if (!valid_csrf($_POST['csrf'] ?? null)) {
        $error = 'Your session expired. Please try again.';
    } elseif (login_admin((string) ($_POST['password'] ?? ''))) {
        header('Location: /admin.php');
        exit;
    } else {
        $error = 'That password was not accepted.';
    }
}

if (is_admin() && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    if (!valid_csrf($_POST['csrf'] ?? null)) {
        $error = 'Your session expired. Please try again.';
    } else {
        try {
            $storeLock = recipe_store_lock();
            $id = trim((string) ($_POST['id'] ?? ''));
            $existing = $id !== '' ? recipe_by_id($id) : null;
            $title = trim((string) ($_POST['title'] ?? ''));
            if ($title === '') {
                throw new RuntimeException('Give the recipe a title.');
            }

            $recipe = array_merge($existing ?? [], [
                'id' => $existing['id'] ?? bin2hex(random_bytes(8)),
                'slug' => $existing['slug'] ?? unique_slug($title),
                'title' => $title,
                'summary' => trim((string) ($_POST['summary'] ?? '')),
                'category' => trim((string) ($_POST['category'] ?? '')) ?: 'Main course',
                'diet' => $existing['diet'] ?? '',
                'prep_minutes' => max(0, (int) ($_POST['prep_minutes'] ?? 0)),
                'cook_minutes' => max(0, (int) ($_POST['cook_minutes'] ?? 0)),
                'servings' => max(1, (int) ($_POST['servings'] ?? 1)),
                'ingredients' => split_lines((string) ($_POST['ingredients'] ?? '')),
                'method' => split_lines((string) ($_POST['method'] ?? '')),
                'notes' => trim((string) ($_POST['notes'] ?? '')),
                'created_at' => $existing['created_at'] ?? gmdate('c'),
                'updated_at' => gmdate('c'),
            ]);

            if (!$recipe['ingredients'] || !$recipe['method']) {
                throw new RuntimeException('Add at least one ingredient and one method step.');
            }

            $recipe = allergen_apply_review($recipe, $_POST);
            $recipe['image'] = upload_recipe_image($_FILES['image'] ?? [], $existing['image'] ?? null);
            $recipes = load_recipes();
            $found = false;
            foreach ($recipes as $index => $item) {
                if (($item['id'] ?? '') === $recipe['id']) {
                    $recipes[$index] = $recipe;
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $recipes[] = $recipe;
            }
            if (!save_recipes($recipes)) {
                throw new RuntimeException('The recipe could not be saved. Check file permissions on the data folder.');
            }
            header('Location: /admin.php?saved=1');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        } finally {
            if (isset($storeLock) && is_resource($storeLock)) { flock($storeLock, LOCK_UN); fclose($storeLock); }
        }
    }
}

if (is_admin() && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (!valid_csrf($_POST['csrf'] ?? null)) {
        $error = 'Your session expired. Please try again.';
    } else {
        $deleteLock = recipe_store_lock();
        $id = trim((string) ($_POST['id'] ?? ''));
        $recipes = load_recipes();
        $target = recipe_by_id($id);
        $recipes = array_values(array_filter($recipes, static fn($recipe) => ($recipe['id'] ?? '') !== $id));
        if ($target && !empty($target['image']) && str_starts_with((string) $target['image'], '/uploads/')) {
            $path = __DIR__ . $target['image'];
            if (is_file($path)) {
                @unlink($path);
            }
        }
        save_recipes($recipes);
        header('Location: /admin.php?deleted=1');
        exit;
    }
}

if (isset($_GET['saved'])) $message = 'Recipe saved.';
if (isset($_GET['deleted'])) $message = 'Recipe deleted.';

$edit = is_admin() && !empty($_GET['edit']) ? recipe_by_id((string) $_GET['edit']) : null;
$recipes = is_admin() ? load_recipes() : [];
usort($recipes, static fn($a, $b) => strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? '')));
$lookup = is_string($_GET['lookup'] ?? null) ? mb_substr(trim($_GET['lookup']),0,120) : '';
$matches = $lookup === '' ? $recipes : array_filter($recipes, static fn(array $r) =>
    mb_stripos(($r['title'] ?? '').' '.($r['category'] ?? ''), $lookup) !== false);
$listPages = max(1,(int)ceil(count($matches)/20));
$listPage = min($listPages,max(1,(int)($_GET['list_page'] ?? 1)));
$listItems = array_slice($matches,($listPage-1)*20,20);
$listLink = static fn(int $n) => '/admin.php?'.http_build_query(['lookup'=>$lookup,'list_page'=>$n]).'#manage';
$browseOptions = recipe_browse_options();
$reviewStates = $edit ? allergen_review($edit) : [];
$reviewDiet = $edit ? recipe_diet_review($edit) : '';
?>
<!doctype html><html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#0d241e"><title>Recipe Admin | You Batter Believe It</title><link rel="icon" href="/assets/batterex.webp" type="image/webp">
<link rel="preload" href="/assets/fonts/fraunces-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/styles.css?v=20261213-kitchen"></head><body class="admin-body"><a class="skip-link" href="#main-content">Skip to main content</a>
<?php require __DIR__ . '/site-header.php'; ?>
<main id="main-content" class="admin-main shell">
<?php if (!admin_configured()): ?>
<section class="admin-login"><p class="eyebrow"><span></span> Setup required</p><h1>One tiny <span class="rainbow-text">setup step.</span></h1><p>Copy <code>config.example.php</code> to <code>config.local.php</code>, then replace <code>CHANGE_ME</code> with a strong admin password. The public recipe site already works without this.</p></section>
<?php elseif (!is_admin()): ?>
<section class="admin-login"><p class="eyebrow"><span></span> Recipe admin</p><h1>Welcome back, <span class="rainbow-text">chef.</span></h1><p>Sign in to add, edit or remove recipes.</p><?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?><form method="post" class="login-form"><input type="hidden" name="action" value="login"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><label><span>Password</span><input type="password" name="password" required autocomplete="current-password"></label><button class="button button-primary" type="submit">Sign in</button></form></section>
<?php else: ?>
<div class="admin-heading"><div><p class="section-number">Recipe manager</p><h1><?= $edit ? 'Edit recipe' : 'Add a new recipe' ?></h1><a class="button button-ghost" href="/bulk-import.php">Bulk Import Recipes</a> <a class="button button-ghost" href="#manage">Find a recipe to edit</a></div><?php if ($edit): ?><a class="button button-ghost" href="/admin.php">Cancel edit</a><?php endif; ?></div>
<?php if ($message): ?><div class="alert success"><?= h($message) ?></div><?php endif; ?><?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>
<div class="admin-grid">
<form class="recipe-form" method="post" enctype="multipart/form-data"><input type="hidden" name="action" value="save"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="id" value="<?= h($edit['id'] ?? '') ?>">
<div class="form-section"><p class="card-kicker">The basics</p><div class="field-grid"><label class="full"><span>Recipe title</span><input name="title" required value="<?= h($edit['title'] ?? '') ?>" placeholder="Sticky toffee pudding"></label><label class="full"><span>Short description</span><textarea name="summary" rows="3" placeholder="What makes this one worth cooking?"><?= h($edit['summary'] ?? '') ?></textarea></label>
<label><span>Dish type</span><select name="category" required><?php foreach ($browseOptions['category'] as $item): ?><option value="<?= h($item) ?>" <?= ($edit['category'] ?? 'Main course') === $item ? 'selected' : '' ?>><?= h($item) ?></option><?php endforeach; ?></select></label>
</div></div>
<div class="form-section"><p class="card-kicker">Timing</p><div class="field-grid thirds"><label><span>Prep minutes</span><input type="number" min="0" name="prep_minutes" value="<?= h((string) ($edit['prep_minutes'] ?? 10)) ?>"></label><label><span>Cook minutes</span><input type="number" min="0" name="cook_minutes" value="<?= h((string) ($edit['cook_minutes'] ?? 20)) ?>"></label><label><span>Servings</span><input type="number" min="1" name="servings" value="<?= h((string) ($edit['servings'] ?? 4)) ?>"></label></div></div>
<div class="form-section"><p class="card-kicker">Ingredients and method</p><label><span>Ingredients, one per line</span><textarea name="ingredients" rows="10" required placeholder="250g flour&#10;2 eggs&#10;200ml milk"><?= h(implode("\n", $edit['ingredients'] ?? [])) ?></textarea></label><label><span>Method, one step per line</span><textarea name="method" rows="10" required placeholder="Heat the oven to 180°C.&#10;Mix the dry ingredients.&#10;Bake until golden."><?= h(implode("\n", $edit['method'] ?? [])) ?></textarea></label><label><span>Cook's note</span><textarea name="notes" rows="4"><?= h($edit['notes'] ?? '') ?></textarea></label></div>
<div class="form-section allergen-admin">
  <p class="card-kicker">Allergen review</p>
  <h2>Review the listed ingredients</h2>
  <p>Review every ingredient, optional addition, topping and substitution in the method and notes. Leave an item unreviewed if you are unsure. Use “Check ingredients or brands” for variable ingredients, such as stock, sauces or packaged blends. “Not listed” never certifies a product or kitchen.</p>
  <label class="allergen-tick"><input type="checkbox" name="allergen_review_confirmed" value="1"><span>Save these review choices for this version of the recipe</span></label>
  <?php foreach (allergen_groups() as $group => $labels): ?>
  <fieldset><legend><?= h($group) ?></legend><div class="allergen-review-grid">
    <?php foreach ($labels as $key => $label): ?><label><span><?= h($label) ?></span><select name="allergen_states[<?= h($key) ?>]">
      <option value="">Not reviewed</option>
      <?php foreach (allergen_states() as $state => $description): ?><option value="<?= h($state) ?>" <?= ($reviewStates[$key] ?? '') === $state ? 'selected' : '' ?>><?= h($description) ?></option><?php endforeach; ?>
    </select></label><?php endforeach; ?>
  </div></fieldset>
  <?php endforeach; ?>
  <fieldset><legend>Dietary review</legend>
    <label><span>Vegetarian or vegan</span><select name="diet_style">
      <option value="">Not confirmed</option>
      <option value="vegetarian" <?= $reviewDiet === 'vegetarian' ? 'selected' : '' ?>>Vegetarian</option>
      <option value="vegan" <?= $reviewDiet === 'vegan' ? 'selected' : '' ?>>Vegan (also shown under vegetarian)</option>
    </select></label>
    <small>Check stocks, sauces, gelatine, cheese and all optional toppings. Leave unconfirmed if suitability varies by product. Dairy and gluten filters use the allergen statuses above.</small>
  </fieldset>
  <small>Edits to the ingredients, method, title, summary or notes invalidate the old review unless you explicitly review the new version. Blank choices never qualify for an allergy filter.</small>
</div>
<div class="form-section"><p class="card-kicker">Picture</p><label class="upload-field"><span>Recipe image</span><input type="file" name="image" accept="image/jpeg,image/png,image/webp"><small>JPG, PNG or WebP. Maximum 8 MB.</small></label><?php if (!empty($edit['image'])): ?><img class="admin-image-preview" src="<?= h($edit['image']) ?>" alt="Current recipe image"><?php endif; ?></div>
<button class="button button-primary" type="submit"><?= $edit ? 'Save changes' : 'Publish recipe' ?> <span aria-hidden="true">↗</span></button>
</form>
<aside class="recipe-list" id="manage">
    <div class="recipe-list-head"><h2>Your recipe book</h2><p><?=number_format(count($matches))?> <?=count($matches)===1?'recipe':'recipes'?><?= $lookup!==''?' found':'' ?></p></div>
    <form class="admin-find" action="/admin.php#manage" method="get">
        <label for="lookup">Title or dish type</label>
        <div class="quick-search">
            <input type="search" id="lookup" name="lookup" value="<?=h($lookup)?>" maxlength="120">
            <button class="button button-primary">Find</button>
        </div>
    </form>
    <?php if ($lookup!==''): ?><a class="text-link" href="/admin.php#manage">Clear search</a><?php endif; ?>
    <?php if (!$matches): ?><p>No recipes to show.</p><?php endif; ?>
    <?php foreach ($listItems as $recipe): ?>
    <div class="admin-recipe-card"><?php if (!empty($recipe['image'])): ?><img src="<?= h($recipe['image']) ?>" alt="" loading="lazy"><?php else: ?><?php kitchen_art($recipe); ?><?php endif; ?><div><small><?= h($recipe['category'] ?? 'Recipe') ?></small><strong><?= h($recipe['title'] ?? '') ?></strong><div class="admin-recipe-actions"><a href="<?= h(recipe_url($recipe)) ?>">View</a><a href="/admin.php?edit=<?= h($recipe['id'] ?? '') ?>">Edit</a><form method="post" onsubmit="return confirm('Delete this recipe?');"><input type="hidden" name="action" value="delete"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="id" value="<?= h($recipe['id'] ?? '') ?>"><button type="submit">Delete</button></form></div></div></div><?php endforeach; ?>
    <?php if ($listPages>1): ?><nav class="recipe-pages" aria-label="Manage recipe pages">
        <?php if ($listPage>1): ?><a href="<?=h($listLink($listPage-1))?>">Previous</a><?php endif; ?>
        <span><?=$listPage?> of <?=$listPages?></span>
        <?php if ($listPage<$listPages): ?><a href="<?=h($listLink($listPage+1))?>">Next</a><?php endif; ?>
    </nav><?php endif; ?>
</aside>
</div>
<?php endif; ?>
</main><?php require __DIR__ . '/site-footer.php'; ?><script src="/script.js?v=20261213-kitchen"></script></body></html>


