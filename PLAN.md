# PLAN: Drupal 11 / PHP 8.4 upgrade for `yse_cascades`

> Generated 2026-12-24 from the scans in the workspace's `INPROGRESS/scans/yse_cascades/` (phpstan level 2 + deprecations, phpcs Drupal/DrupalPractice/PHPCompatibility, rector dry-run, PHP 8.4 lint, Composer resolution and a Kernel install/uninstall smoke test on Drupal 11.5.1; 10.6.24 results are kept for reference only). **Target: Drupal `^11.5` only, released as `v3.0.0`.** This file is a plan only. No code was changed. Overall programme: `INPROGRESS/D11 UPGRADE TRACKER.md`.

## 1. Summary

- **What it does:** Support arbitrary levelups in a hierarchy for nav and data passthrough.
- **Size:** ~2459 lines of PHP (excluding tests) → **L**
- **Risk:** High
- **Execution wave:** Wave 4 (large / sensitive)

## 2. Current state

| Item | Value |
|---|---|
| `core_version_requirement` | `^9 || ^10` |
| info.yml `version:` | `v2.0.5` (becomes `v3.0.0`) |
| Latest git tag | `v2.1.1` |
| composer.json `require` | `{}` |
| info.yml dependencies | `drupal:help`, `menu_item_extras:menu_item_extras`, `menu_entity_index:menu_entity_index` |
| Composer resolve on D11.5 | resolves |
| Composer resolve on D10.6 (reference only) | resolves |
| Install smoke `yse_cascades` D11.5 / D10.6 (reference) | **FAIL** / pass |
| Uncommitted in working tree | `?? PLAN-primary-logic-fix.md` (not touched; not in the d11 commit) |

Smoke-test failures (the harness forces `core_incompatible: FALSE`, so these are code/config problems, not the version constraint; a failure on both cores is pre-existing):

- `yse_cascades` on D11.5: `TypeError: Drupal\Core\Entity\Sql\DefaultTableMapping::requiresDedicatedTableStorage(): Argument #1 ($storage_definition) must be of type Drupal\Core\Field\FieldStorageDefinitionInterface, null given, called in web/core/lib/Drupal/Core/Entity/Sql/DefaultTableMapping.php on line 335`

## 3. Target

- `core_version_requirement: ^11.5`
- PHP 8.3 and 8.4: no deprecations under `php -l` / PHPCompatibility `testVersion 8.3-`
- phpstan level 2 with deprecation rules: **0 errors** (other than justified ignores)
- phpcs `Drupal,DrupalPractice`: **0 errors**; remaining warnings listed and justified
- info.yml `version: v3.0.0`; released as tag `v3.0.0`
- Installs and uninstalls cleanly on D11.5; existing tests pass
- Drupal 10 is **out of scope**: no `DeprecationHelper` BC wrappers; call the D11 APIs directly
- Hooks may stay procedural; converting to `#[Hook]` classes is optional and not required for 3.0.0

## 4. Blockers

- **D11-only install failure:** enabling the module on D11.5 throws `TypeError: DefaultTableMapping::requiresDedicatedTableStorage(): Argument #1 must be FieldStorageDefinitionInterface, null given` during the menu-router rebuild (via `MenuLinkContentDeriver` entity query) right after `yse_cascades_entity_base_field_info()` adds the `primary` base field (yse_cascades.module:60). **The same install passes on D10.6.** Likely cause: `hook_install()` also calls `installMenuLinkContentAddPrimaryField()`, so the base field is visible before its storage definition is installed; D11 resolves the table mapping more strictly. Reproduce with the harness smoke test before changing code.
- Land the separate `PLAN-primary-logic-fix.md` (untracked) work on `main` first; this plan assumes it.

## 5. Required changes

### 5.1 `info.yml` and `composer.json`

- [ ] `core_version_requirement: ^11.5`
- [ ] `version: v3.0.0` (set by hand; replaces the tagbump step)
- [ ] `drupal:help` OK; also declare `drupal:menu_link_content`, `drupal:node`.
- [ ] composer.json `require`: `"drupal/core": "^11.5"`; `"drupal/menu_item_extras": "^3"  (resolved 3.2.0)`; `"drupal/menu_entity_index": "^1"  (resolved 1.7.0)`; `"php": ">=8.3"`
- [ ] composer.json currently has an empty `require`, so add the entries above (the type stays `drupal-custom-module`).

### 5.2 Deprecations (Drupal core / contrib)

phpstan reports no deprecated API usage.

### 5.3 PHP 8.4

No PHP 8.4 deprecations found by `php -l` (8.4.29), phpstan or PHPCompatibility.

### 5.4 Repo-specific fixes (manual)

- [ ] **Bug:** `getPrimaryFieldDefinition()` is called as a bare function inside `FieldUtils` (src/Service/FieldUtils.php:194,250): should be `$this->getPrimaryFieldDefinition()`; fatal when that path runs.
- [ ] Docblock/property types lack leading backslash: `Drupal\menu_entity_index\TrackerInterface` resolves to `Drupal\yse_cascades\Service\Drupal\…` (FieldUtils.php:75,264,308,428).
- [ ] `variable.undefined`: `$fields` (FieldUtils.php:252), `$menu_link_primary` (473), `$form_id` (NodeFormUtils.php:182).
- [ ] Base field install: let core install the storage on module install (provider is set to `yse_cascades`), and remove the duplicate `installMenuLinkContentAddPrimaryField()` call from `hook_install()`, keeping it only in an update hook guarded by `getFieldStorageDefinition('primary', 'menu_link_content') === NULL`.
- [ ] Remove the `\Drupal::service('entity_type.manager')->getDefinition()` call inside `hook_entity_base_field_info()` (.module:55-57): calling the entity type manager inside field-info hooks risks recursion.
- [ ] Rector: name import for `FormState` in `yse_cascades_form_node_form_alter()`; type it as `FormStateInterface`.
- [ ] phpcs: 614 errors, 197 warnings (comment style dominates; run phpcbf, then fix by hand).

### 5.5 Other phpstan findings

Total **44** at level 2: 0 deprecation, 0 PHP 8.4, 9 unknown class/function or wrong arg count, 15 type-narrowing (undefined method/property on an interface, possibly undefined variable), 15 DI style (`\Drupal` in classes, `new static`), 5 other.

Unknown class/function or wrong argument count (fix all of these):

```
src/Service/FieldUtils.php:75:Property Drupal\yse_cascades\Service\FieldUtils::$tracker has unknown class Drupal\yse_cascades\Service\Drupal\menu_entity_index\TrackerInterface as its type. [identifier=class.notFound]
src/Service/FieldUtils.php:194:Function getPrimaryFieldDefinition not found. [identifier=function.notFound]
src/Service/FieldUtils.php:250:Function getPrimaryFieldDefinition not found. [identifier=function.notFound]
src/Service/FieldUtils.php:264:Call to method getTrackedEntityTypes() on an unknown class Drupal\yse_cascades\Service\Drupal\menu_entity_index\TrackerInterface. [identifier=class.notFound]
src/Service/FieldUtils.php:308:Call to method getTrackedEntityTypes() on an unknown class Drupal\yse_cascades\Service\Drupal\menu_entity_index\TrackerInterface. [identifier=class.notFound]
src/Service/FieldUtils.php:428:Call to method getTrackedEntityTypes() on an unknown class Drupal\yse_cascades\Service\Drupal\menu_entity_index\TrackerInterface. [identifier=class.notFound]
yse_cascades.tokens.inc:209:Class MenuLinkInterface not found. [identifier=class.notFound]
yse_cascades.tokens.inc:370:Class MenuLinkContentInterface not found. [identifier=class.notFound]
yse_cascades.tokens.inc:371:Call to method getPluginId() on an unknown class MenuLinkContentInterface. [identifier=class.notFound]
```

- [ ] Fix type-narrowing findings with `instanceof` guards or `@var` tags; don't widen signatures.
- [ ] DI-style findings (`\Drupal` calls in classes, `new static()`): inject services where cheap, otherwise accept and list in `phpstan.neon` ignoreErrors with a reason.

### 5.6 Coding standards (phpcs)

**614 errors, 197 warnings**; phpcbf can fix **591** automatically. Top sniffs:

| Count | Sniff |
|---:|---|
| 166 | `Drupal.Commenting.InlineComment.NoSpaceBefore` |
| 85 | `Drupal.Commenting.InlineComment.NotCapital` |
| 79 | `Drupal.Commenting.InlineComment.InvalidEndChar` |
| 46 | `Drupal.Files.LineLength.TooLong` |
| 32 | `SlevomatCodingStandard.Namespaces.UnusedUses.UnusedUse` |
| 30 | `DrupalPractice.Commenting.CommentEmptyLine.SpacingAfter` |
| 27 | `Drupal.Commenting.FunctionComment.Missing` |
| 25 | `Drupal.WhiteSpace.ScopeIndent.IncorrectExact` |
| 24 | `DrupalPractice.Objects.GlobalFunction.GlobalFunction` |
| 21 | `Drupal.Scope.MethodScope.Missing` |

- [ ] Run `phpcbf` first, then fix the rest by hand.
- [ ] `Drupal.InfoFiles.AutoAddedKeys.Version` (if reported) is an **accepted exception**: the `version:` key is kept on purpose (`v3.0.0` now; `tagbump.sh` uses it for later patch releases).
- [ ] `Drupal.Files.TxtFileLineLength` hits in `.md` files are low priority; wrap README/docs at 80 chars when convenient.

### 5.7 Rector (dry run)

Would change **1** file(s): `yse_cascades.module:1`.
Rules applied: name imports only (no deprecation rules).

- [ ] Apply with the shared config (D11.5 minimum, 11.1–11.4 breaking sets on, BC wrappers off), then review every hunk.

## 6. Verification

Run from the harness root (`~/d11-harness`); the shared configs live in the workspace's `INPROGRESS/qa/`.

```bash
/workspace/INPROGRESS/qa/scan.sh yse_cascades     # re-runs lint, phpstan, phpcs, rector into INPROGRESS/scans/yse_cascades/
/opt/qa/stan/vendor/bin/phpstan analyse -c /workspace/INPROGRESS/qa/phpstan.neon --autoload-file vendor/autoload.php web/modules/custom/yse_cascades
/opt/qa/coder/vendor/bin/phpcs --standard=/workspace/INPROGRESS/qa/phpcs.xml /workspace/yse_cascades
SMOKE_MODULES=yse_cascades vendor/bin/phpunit -c phpunit.xml web/modules/smoke_harness/tests
```

- [ ] phpstan: 0 errors; phpcs: 0 errors; `php -l` clean on 8.4
- [ ] Composer resolves `slattery/yse_cascades:dev-d11` in the D11 harness
- [ ] Smoke install/uninstall passes on D11.5
- [ ] Manual check: Enable on a site with menu_item_extras; set *primary* on one of several menu links for a node and confirm the node form loads that link; check `drush entity:updates` reports nothing pending.

Harness caveat: the container's SQLite is 3.40.1, below D11's 3.45 minimum, so the D11 harness has a **harness-only** patch to `SQLITE_MINIMUM_VERSION`. Do the final manual check on a real D11 site (MySQL/MariaDB).

## 7. Release

1. Do the code changes above on this `d11` branch (this PLAN.md is its first commit), including `version: v3.0.0` in info.yml.
2. From the host: `git push -u origin d11`, open a PR against `main`, review, and merge.
3. **Do not run `tagbump.sh` for this release** (it only bumps the patch number). Tag by hand on `main` after the merge: `git tag -a v3.0.0 -m "version v3.0.0: Drupal ^11.5" && git push origin v3.0.0`.
4. `tagbump.sh` resumes for later fixes (`v3.0.0` → `v3.0.1`, …). Sites still on Drupal 10 must stay on the v2.1.1 line.
