<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_cascades\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests installing and uninstalling the module on a site with menu links.
 */
#[Group('yse_cascades')]
#[RunTestsInSeparateProcesses]
class InstallTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'field', 'text', 'filter', 'node'];

  /**
   * Tests that the primary field and the example fields come and go.
   */
  public function testInstallAndUninstall(): void {
    $this->installEntitySchema('user');
    $this->installSchema('user', ['users_data']);
    $this->installEntitySchema('node');
    $this->installConfig(['system', 'field', 'filter', 'node']);
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    Node::create(['type' => 'page', 'title' => 'Page'])->save();
    $installer = \Drupal::service('module_installer');
    $installer->install(['menu_ui', 'menu_item_extras']);
    foreach (['First', 'Second'] as $title) {
      MenuLinkContent::create([
        'title' => $title,
        'link' => ['uri' => 'entity:node/1'],
        'menu_name' => 'main',
        'bundle' => 'main',
      ])->save();
    }

    \Drupal::service('module_installer')->install(['yse_cascades']);

    $this->assertTrue(\Drupal::database()->schema()->fieldExists('menu_link_content_data', 'primary'));
    $this->assertArrayNotHasKey('menu_link_content', \Drupal::entityDefinitionUpdateManager()->getChangeList());
    $this->assertNotNull(\Drupal::entityTypeManager()->getStorage('entity_form_mode')->load('menu_link_content.nodeform'));
    $fields = \Drupal::service('entity_field.manager')->getFieldDefinitions('menu_link_content', 'main');
    foreach (['field_catalog_sharepoint', 'field_levelup_homenode', 'field_path_prefix', 'field_path_shortcode'] as $name) {
      $this->assertArrayHasKey($name, $fields);
    }
    // One of the two links to the page is its primary link.
    $storage = \Drupal::entityTypeManager()->getStorage('menu_link_content');
    $this->assertSame('1', $storage->load(1)->get('primary')->value);
    $this->assertEmpty($storage->load(2)->get('primary')->value);

    // The update for old sites creates the field if it is missing.
    \Drupal::moduleHandler()->loadInclude('yse_cascades', 'install');
    $this->assertSame('The field already exists.', (string) yse_cascades_update_9005());
    $manager = \Drupal::entityDefinitionUpdateManager();
    $manager->uninstallFieldStorageDefinition($manager->getFieldStorageDefinition('primary', 'menu_link_content'));
    $this->assertSame('Created the field.', (string) yse_cascades_update_9005());
    $this->assertArrayNotHasKey('menu_link_content', $manager->getChangeList());

    \Drupal::service('module_installer')->uninstall(['yse_cascades']);

    $this->assertFalse(\Drupal::database()->schema()->fieldExists('menu_link_content_data', 'primary'));
    $this->assertCount(2, \Drupal::entityTypeManager()->getStorage('menu_link_content')->loadMultiple());
  }

}
