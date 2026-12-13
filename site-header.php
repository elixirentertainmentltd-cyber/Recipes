<?php
// Decorative kitchenware, never a representation of a dish or its ingredients.
function kitchen_art(array $item): void {
    $seed = hexdec(substr(md5($item['slug'] ?? $item['title'] ?? ''), 0, 6));
    $options = match (strtolower($item['category'] ?? '')) {
        'breakfast','brunch' => [13,3,10,6],
        'baking','dessert','pie' => [7,8,4,10,12],
        'pasta','salad' => [11,1,15],
        'drinks' => [6,9],
        'air fryer' => [5,12,2,15,9],
        'soup','one-pot','slow cooker','curry' => [14,0,2],
        'lunch','sandwich','snack' => [15,9,1,13],
        default => [0,1,2,3,4,9,12,15],
    };
    $tile = $options[$seed % count($options)];
    ?><span aria-hidden="true" class="kitchen-art tint-<?= $seed % 6 ?>"><i style="--col:<?= $tile%4 ?>;--row:<?= intdiv($tile,4) ?>"></i></span><?php
}

function save_control(array $item): void { ?>
  <button class="save" type="button" data-save="<?=h(recipe_url($item))?>" data-title="<?=h($item['title'] ?? '')?>" aria-label="Save recipe: <?=h($item['title'] ?? '')?>" aria-pressed="false" hidden>
    <svg width="21" height="21" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M12 21 3.5 12.4C-2 5.6 6.7-1 12 6c5.3-7 14-.4 8.5 6.4Z"/></svg>
    <span>Save</span>
  </button>
<?php } ?>
<header class="site-header">
  <a class="brand" href="/" aria-label="You Batter Believe It home"><img src="/assets/elixir-recipes-logo.webp" alt="" width="220" height="110"></a>
  <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="site-nav" hidden><span class="menu-icon" aria-hidden="true"><span></span><span></span><span></span></span><span>Menu</span></button>
  <nav id="site-nav" class="site-nav" aria-label="Primary navigation">
    <a href="<?=empty($onRecipeIndex) ? '/' : ''?>#recipes">Recipes</a><a href="<?=empty($onRecipeIndex) ? '/' : ''?>#allergy-filters">Allergy options</a><a href="<?=empty($onRecipeIndex) ? '/' : ''?>#about">About</a>
    <button type="button" data-box-open hidden aria-haspopup="dialog">Favourites <span data-saved-count></span></button>
    <?php if (is_admin()): ?><a href="/admin.php">Manage recipes</a><a class="nav-cta" href="/admin.php?logout=1">Sign out</a><?php else: ?><a class="nav-cta" href="/admin.php">Recipe admin</a><?php endif; ?>
  </nav>
</header>
<dialog class="recipe-box" aria-labelledby="saved-heading">
  <form method="dialog"><button aria-label="Close favourites">×</button></form>
  <h2 id="saved-heading">Your favourites</h2>
  <p>Saved in this browser. Your current search and allergy filters don’t apply to this list.</p>
  <ul></ul><p data-empty>Tap the heart on a recipe to save it here.</p>
</dialog>
<div class="save-feedback" role="status"></div>
