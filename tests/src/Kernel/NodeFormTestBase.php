<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_cascades\Kernel;

use Drupal\menu_link_content\MenuLinkContentInterface;
use Drupal\system\Entity\Menu;

/**
 * Sets up three menus and the reports for the node form tests.
 */
abstract class NodeFormTestBase extends CascadesKernelTestBase {

  /**
   * The name of the shortcode element.
   */
  protected const string SHORTCODE = 'menu[extra][field_path_shortcode][0][value]';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // The tracker reads its settings once, so set them before the container is
    // rebuilt.
    \Drupal::configFactory()->getEditable('menu_entity_index.configuration')
      ->set('menus', ['main'])
      ->set('entity_types', ['node'])
      ->save();
    \Drupal::service('module_installer')->install(['help']);
    foreach (['other', 'plain'] as $menu) {
      Menu::create(['id' => $menu, 'label' => $menu])->save();
    }
    foreach (['main', 'other'] as $menu) {
      $this->addLinkField('field_path_shortcode', 'string', $menu);
      $this->addLinkField('field_catalog_sharepoint', 'boolean', $menu);
    }
    $this->allowMenus(['main', 'other', 'plain']);
  }

  /**
   * Loads the only menu link of the site.
   */
  protected function onlyLink(): MenuLinkContentInterface {
    $links = \Drupal::entityTypeManager()->getStorage('menu_link_content')->loadMultiple();
    $this->assertCount(1, $links);
    return reset($links);
  }

}
