# Elixir Recipes

A recipe library for the WE ARE ELIXIR family, built around the **You Batter Believe It** identity and the shared Elixir web design language.

## What this site includes

- Public recipe library with search and category filters
- Individual recipe pages with ingredients, method, timings and notes
- Private recipe management area for adding, editing and deleting recipes
- Recipe image uploads
- Responsive mobile navigation and layouts
- Accessible keyboard focus states and form controls
- Elixir family colour system, typography, cards, spacing and rainbow accents
- JSON file storage so the first version does not require a database

## Hosting

The site is designed for standard PHP hosting. The recipe store uses `recipes_file` from `config.local.php` when configured, otherwise a writable sibling `elixir-recipes-storage/recipes.json`, with `data/recipes.runtime.json` as fallback. `data/recipes.json` is a legacy import source. Uploaded recipe images are stored in `uploads/`.

Before using the admin area, copy `config.example.php` to `config.local.php` and set a strong admin password. `config.local.php` is ignored by Git.

The web server must be able to write to the configured recipe store and `uploads/`. Preserve these hosted files during deployment.

## Brand reference

The build follows the WE ARE ELIXIR web design standard documented in ElixirBrain and uses the live We Are Elixir website as the visual reference. The supplied You Batter Believe It / Elixir Recipes artwork is used as the primary site logo.


## Elixir design refresh

Home, recipe pages (including 404), login, setup and recipe management share the same header and footer. The black/rainbow family styling retains the existing logo, wording, recipe records and admin workflow. Batterex uses the existing supplied artwork, resized and compressed for the web; the mascot introduction sits below the recipe library.

The home feature follows the latest recipe, with a branded cover for an empty library. Search and filters submit without JavaScript. Navigation is visible without JavaScript; enhanced mobile navigation closes on Escape, outside click, focus leaving, link selection and breakpoint changes. Recipe checkboxes are temporary cooking aids and reset on reload. Print styles omit navigation, photos and controls.

Validation: `php -l` for PHP source, `python3 tests/render.py` for 13 isolated template scenarios, and `node --check script.js`. CI uses PHP 8.3 with mbstring. Tests copy source to a temporary directory and use fixture data, never live storage.

Before release, check 320px, 390px, 768px and desktop layouts, keyboard menus, print preview and the existing authenticated add/edit/upload workflow on staging. Visual browser checks and hosted uploads cannot be confirmed by CLI rendering.


## Simplified recipe browsing

Public browsing now uses search and dish type only. Cuisine, occasion and tags have been removed from the public pages, admin forms and advertised API schema. Old query parameters no longer filter results. Older imports can still contain the retired fields; their values are ignored. Editing a recipe preserves any legacy stored metadata without showing it, and new recipes omit these fields. Recipe storage and backups are unchanged.

## Recipe finder and allergen review

The finder supports multi-word ingredient search, dish type, total time and
sorting. Pages contain 24 results and preserve the selected filters. Older
dish-type links still work. The recipe page has a printable ingredient list,
an optional one-step cooking view, and checklist/copy controls.

The admin review uses individual states for the 14 UK regulated allergen
groups and four additional ingredients (corn, tomatoes, oranges and peas).
The public avoidance filter includes only recipes explicitly marked as
**not listed in the written recipe** for every selection. Unreviewed
recipes, positive matches and brand-dependent checks do not qualify.
No keyword scan, import or missing field implies an allergen is absent.
Review optional additions, toppings, seasoning and notes before confirming,
and use the brand-check state for variable products. Readers must still check
the product labels and avoid cross-contact. None of the states is a guarantee
about a food someone makes.

Starter annotations were checked against eight existing written recipes;
they apply only when that exact recipe fingerprint matches. Explicit review
from the editor takes precedence. Any change to the title, summary, ingredient
list, method or notes invalidates the old review until explicitly reviewed
again. Bulk import does not confirm allergen reviews. This release does not
replace the hosted recipe data, change credentials, or require a database
migration. Check the live starter matches after deployment before reporting
that reviews are available publicly.

The **Hide recipes that mention** field adds one ingredient at a time with
no fixed item limit, plus individual remove and clear buttons. Names stay in
the visitor’s current session rather than in pagination links. This searches
recipe wording only; it never verifies the contents of packaged ingredients.

Dietary filters combine with existing choices. Dairy and coeliac/gluten options
use explicit not-listed statuses for milk and the whole gluten cereal group,
respectively. These are written-ingredient matches, not free-from guarantees.
Vegetarian and vegan require explicit dietary review; vegan also matches
vegetarian. Assumptions about titles, tags and missing reviews never qualify.

The finder uses compact preference/ingredient controls, with the detailed
allergen checklist collapsed until needed. Recommended is a meals-first
order and does not alter eligibility; Newest, Quickest and A–Z remain.
Six additional existing recipes have version-specific written-ingredient
reviews. A visible method edit still invalidates their review.

The recipe library leads with compact results. Search and filters open on demand;
shortcut buttons preserve pending filters. Blank artwork is never rendered
as a recipe photo. Dietary labels stay short and the written ingredient
limitations remain in the finder and each recipe's allergen guidance.

## Recipe downloads

Every public recipe has a **Download PDF** button. It creates a branded, printable A4 PDF on demand from the same current recipe and allergen-review records as the page. No pre-generated files, server packages or external PDF service are needed. Longer recipes continue on additional pages. Print recipe is still available.

The PDF engine and fonts are pinned and self-hosted under `assets/recipe-pdf/`; licences are included. Run `node tests/recipe-pdf.cjs` (requires Poppler) to exercise short/long exports, fractions and allergen states.
