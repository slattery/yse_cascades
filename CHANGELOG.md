# Changelog

## v3.0.0

Requires Drupal 11.5 and PHP 8.3 or later. Sites on Drupal 10 should stay on
v2.1.

Before updating, check that Pathauto, Token and Menu UI are installed. They were
always needed, but are only now declared. Then run the database updates.

### Changed: the primary menu link

A page with menu links now has exactly one primary link.

- Ticking *Primary* on a link clears it on the others. Before, the new choice
  was silently undone, so the primary link could never be changed.
- Links that are made on the page form become primary if the page has no other
  primary link. Before, they had no value.
- The database update gives pages without a primary link, or with more than one,
  the link that they use now. Aliases and tokens should not change.

### Changed: tokens

- Onestop and levelup tokens end at the nearest link that is ticked. Before,
  `join`, `count`, `last` and similar also included the ones above it. Tokens
  that end in `first` or `levelup` give the same as before.
- `values` and `source` without anything after them give a list with commas,
  instead of the word "Array".
- `source` leaves out links that do not go to a page, instead of adding empty
  values.
- Paths no longer start with a slash if the levelup link has no prefix.

### Changed: for code that uses the services

- Method names are now in lowerCamelCase, such as `getMenuLinkDefaults()` for
  `get_menu_link_defaults()` and `climbAndGather()` for `climb_and_gather()`.
- The constructors have other arguments, and most helper methods are protected.
- The functions `_get_cascades_token_family()`, `_swapout_stepself()` and
  `_assemble_stepparents_array()` are gone.

### Fixed

- The module could not be installed on Drupal 11.
- Errors on the edit form of a page without the Help module, and on that of
  other content that is in the menu entity index, such as blocks.
- An error for `stepself` in menus without a shortcode field.
- An error when choosing a parent link that comes from a view.
- The fields were lost if the title of a new menu link was left empty.
- The form did not find links that were created together with a draft, and made
  a second one.
- Pages with cascades tokens stayed cached after a menu link changed, and those
  with a levelup `mlid` token were never cached.
- PHP warnings for links that do not go to a page.
- The report on the page form showed token names that do not exist.

### Added

- Help topics, a new README and automated tests.
