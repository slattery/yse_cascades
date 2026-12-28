# YSE Cascades

## Introduction

This module lets fields on menu links act as signals in a hierarchy. Pages can
take values from the menu links above them, through tokens. For example:

- URL aliases that follow the menu, with a short name for each step.
- The home page of the section that a page belongs to.
- A list of all pages above this one that have a box ticked.

It also puts the fields of the menu link on the form of the page, and reports
there which menu links go to the page and which values it can use.

## Requirements

- Drupal 11.5 or later, with the core Custom Menu Links, Menu UI and Node
  modules
- PHP 8.3 or later
- [Menu Item Extras](https://www.drupal.org/project/menu_item_extras) 3.2
- [Menu Entity Index](https://www.drupal.org/project/menu_entity_index) 1.7
- [Pathauto](https://www.drupal.org/project/pathauto) 1.13
- [Token](https://www.drupal.org/project/token) 1.15

Sites on Drupal 10 should stay on version 2.1.

## Installation

Install as you would any custom Drupal module. If this repository is listed in
your project's `composer.json`:

```bash
composer require slattery/yse_cascades:^3.0
drush pm:install yse_cascades
```

When updating from version 2, read [CHANGELOG.md](CHANGELOG.md) first, then run
the database updates.

The module adds four example fields to the main menu:
`field_catalog_sharepoint`, `field_levelup_homenode`, `field_path_prefix` and
`field_path_shortcode`.

## Configuration

### Fields

Add fields to a menu at *Structure > Menus > (menu) > Manage fields*. The start
of the machine name decides what a field does:

| Field | Type | What it gives |
|---|---|---|
| `field_onestop_*` | Boolean | The nearest link, going up, where it is ticked |
| `field_catalog_*` | Boolean | All links, going up, where it is ticked |
| `field_collect_*` | Text | All its values, going up |
| `field_feature_*` | Text | Its value on the link of the page itself only |
| `field_levelup_*` | Boolean | The nearest link where it is ticked, with its page |
| `field_path_shortcode` | Text | A short name for paths, instead of the title |
| `field_path_prefix` | Text | The start of paths, on levelup links only |

Going up starts at the link of the page itself. Empty values are skipped. Add
only one levelup field to each menu: paths use the first one.

### Page form

The fields show under *Menu settings* on the form of a page if they are in the
*Node Menu Form* display of the menu, at *Manage form display*. Only text
fields, checkboxes and select lists with one value are supported. People need
the *Administer menus and menu links* permission.

To show the two reports, choose the menus and entity types to track at
*Configuration > Search and metadata > Menu Entity Index*, then place *Menu
Links* and *Inheritance Node List* in the form display of the content type.

### Primary link

If several menu links go to the same page, only the primary one is used for the
page form and for tokens. To choose another one, edit that menu link and tick
*Primary*: the others are cleared. If the primary link is deleted, the first
link in the default menu of the content type is used until another link to the
page is saved. Only links that are stored as `entity:node/1` count, which is
what choosing a page by its title does.

### Tokens

Replace `field_` with `token_` in the name of the field. The tokens start with
`node:`, or with `current-page:` for the page that is being viewed.

| Token | Result |
|---|---|
| `[node:cascades:token_catalog_x:values:join:, ]` | Titles of the links |
| `[node:cascades:token_catalog_x:source:join:, ]` | IDs of their pages |
| `[node:cascades:token_onestop_x:source:first]` | ID of the page |
| `[node:cascades:token_collect_x:values:join:-]` | Values of the field |
| `[node:cascades:token_feature_x:values:first]` | Value of the field |
| `[node:cascades:token_levelup_x:levelup]` | ID of the levelup page |
| `[node:cascades:token_levelup_x:levelup:node:title]` | Any token of the page |
| `[node:cascades:token_levelup_x:levelup:content:title]` | Any token of its link |
| `[node:cascades:stepparents:join-path]` | Path of the links above |
| `[node:cascades:stepself]` | Shortcode or title of the link itself |

Links that do not go to a page have no ID, so `source` leaves them out.

### URL aliases

Use this Pathauto pattern to let aliases follow the menu:

```
[node:cascades:stepparents:join-path]/[node:cascades:stepself]
```

The path starts at the nearest levelup link, with its prefix and shortcode. For
the levelup page itself, only the prefix comes before its shortcode. For
example, with the prefix `about` and the shortcode `team` on the levelup link,
a page two steps below it gets `about/team/staff/jane-doe`.

- An alias is made before the menu link of a new page exists. Save the page
  again to get the right one. The same goes for the pages below a menu link
  that has changed.
- Pathauto cleans the values of field tokens. If they contain slashes to keep,
  add the last part of the token to *Safe tokens* in Pathauto's settings.

With the core Help module installed, see also `/admin/help/yse_cascades`.

## Maintainers

- [slattery](https://github.com/slattery)
