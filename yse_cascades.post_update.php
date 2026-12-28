<?php

/**
 * @file
 * Post update functions for the YSE Cascades module.
 */

use Drupal\yse_cascades\Service\PrimaryLink;

/**
 * Give every page with menu links exactly one primary menu link.
 */
function yse_cascades_post_update_single_primary() {
  return t('Pages whose primary menu link was set: @count', [
    '@count' => \Drupal::service(PrimaryLink::class)->repair(),
  ]);
}
