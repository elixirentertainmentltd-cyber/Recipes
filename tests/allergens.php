<?php

declare(strict_types=1);

require dirname(__DIR__) . '/allergens.php';

function expect(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
$recipe = ['slug'=>'test-recipe', 'title'=>'Plain potato', 'ingredients'=>['1 potato'], 'method'=>['Cook it.'], 'notes'=>'', 'summary'=>''];
expect(count(allergen_labels()) === 18, 'Keep the regulated 14 and four additional items.');
expect(!allergen_matches($recipe, ['milk']), 'Legacy absence of metadata must never pass.');
expect(allergen_apply_review($recipe, ['allergen_states'=>['milk'=>'not-listed']]) === $recipe, 'Unchecked review form cannot record a ready state.');
$checked = allergen_apply_review($recipe, ['allergen_review_confirmed'=>'1', 'allergen_states'=>['milk'=>'not-listed','egg'=>'check','maize'=>'contains']]);
expect(allergen_matches($checked, ['milk']), 'Explicit written review should match.');
expect(!allergen_matches($checked, ['milk','orange']), 'All selected items must be positively reviewed.');
expect(!allergen_matches($checked, ['egg']), 'Variable brands block the filter.');
expect(!allergen_matches($checked, ['maize']), 'Presence blocks the filter.');
foreach (['title'=>'A different recipe', 'ingredients'=>['potatoes','milk'], 'method'=>['Add milk.'], 'notes'=>'Serve with cream.', 'summary'=>'Stir in yoghurt.'] as $key => $changed) {
    expect(!allergen_matches(array_replace($checked, [$key=>$changed]), ['milk']), 'Edit must invalidate ' . $key);
}
expect(!allergen_matches(array_replace($checked, ['allergen_review'=>['fingerprint'=>'bad', 'states'=>['milk'=>'not-listed']]]), ['milk']), 'Bad fingerprint must fail closed.');
$cleared = allergen_apply_review($checked, ['allergen_review_confirmed'=>'1','allergen_states'=>[]]);
expect(!allergen_matches($cleared, ['milk']), 'Explicit clear returns to unknown.');
try {
    allergen_apply_review($recipe, ['allergen_review_confirmed'=>'1','allergen_states'=>['milk'=>['not-listed']]]);
    throw new LogicException('Unexpected allowed malformed state.');
} catch (RuntimeException $expected) {}
echo "Allergen review controls and invalidation checks passed.\n";
