<?php

// Editorial review of the exact public ingredient lists, method and notes, 4 December 2026.
// 'Not listed' is not a claim about packaged ingredients, preparation or cross-contact.
// If anyone edits a recipe, the hash invalidates that review. An explicit admin review overrides it.
$notListed = array_fill_keys(explode(' ', 'celery gluten-cereals crustaceans egg fish lupin milk molluscs mustard tree-nuts peanut sesame soya sulphites maize tomato orange pea'), 'not-listed');
return [
    'kiwi-cucumber-mint-smoothie' => ['fingerprint' => 'c9f3d913069f9d004ac4a164700bff402c82279cc26ac2642d5456d008b1e307', 'states' => $notListed, 'diet' => 'vegan'],
    'pomegranate-orange-fresh-juice' => ['fingerprint' => '3fe746d71f4e9eafd2a65c20931f7eddc7a4a22d803dc74bc3d2314f28c21e46', 'states' => array_replace($notListed, ['orange' => 'contains']), 'diet' => 'vegan'],
    'fresh-lemon-ginger-honey-tea' => ['fingerprint' => '6e800253f3622683b0b8d674bc6410a5477fa6838beeb420ca128968b46fcbf3', 'states' => $notListed, 'diet' => 'vegetarian'],
    'warm-apple-cinnamon-infusion' => ['fingerprint' => '626846cbfed3f744b71bd199f11e825cdf92333d5300a8bf3952dc5bd8ab165d', 'states' => $notListed, 'diet' => 'vegetarian'],
    'air-fryer-rosemary-potato-wedges' => ['fingerprint' => '5be225e38b3ca705cc475983bfba8525316f8256dd56dc8d22d19c0889e4009f', 'states' => $notListed, 'diet' => 'vegan'],
    'air-fryer-sweet-potato-chips-with-paprika' => ['fingerprint' => '856feec246052da05ecc70a6d405c078449697d3f736027bb814f90b1d9568bd', 'states' => $notListed, 'diet' => 'vegan'],
    'air-fryer-hasselback-baby-potatoes' => ['fingerprint' => 'baf2aef30c19d18b298d30e5cc02c852d1f75b9159173e5653170eccc781eed4', 'states' => $notListed, 'diet' => 'vegan'],
    'parmesan-and-garlic-roasted-broccoli' => ['fingerprint' => 'cf54afad265d98549082e83dd8e0a873676b14082c2a6682aabd9fc1c41c8cdc', 'states' => array_replace($notListed, ['milk' => 'contains', 'egg' => 'check'])],
];
