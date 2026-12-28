<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_cascades\Kernel;

use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the two reports on the edit form.
 */
#[Group('yse_cascades')]
#[RunTestsInSeparateProcesses]
class NodeFormReportTest extends NodeFormTestBase {

  /**
   * Tests the two reports on the form.
   */
  public function testReports(): void {
    $this->createLink($this->createPage('Page'), ['field_catalog_sharepoint' => 1, 'primary' => 1]);
    // They are hidden until the form display shows them.
    $this->drupalGet('node/1/edit');
    $this->assertNull($this->getSession()->getPage()->find('css', '[data-drupal-selector="edit-menu-entity-index"], [data-drupal-selector="edit-cascades-for-node"]'));
    \Drupal::service('entity_display.repository')->getFormDisplay('node', 'page')
      ->setComponent('menu_entity_index')
      ->setComponent('cascades_for_node')
      ->save();
    $this->drupalGet('node/1/edit');
    $index = $this->getSession()->getPage()->find('css', '[data-drupal-selector="edit-menu-entity-index"] table')->getText();
    $this->assertStringContainsString('Menu Label Level Primary', $index);
    $this->assertStringContainsString('Main navigation Page link 0 1', $index);
    $tokens = $this->getSession()->getPage()->find('css', '[data-drupal-selector="edit-cascades-for-node"] table');
    $this->assertStringContainsString('cascades:token_catalog_sharepoint catalog Page link', $tokens->getText());
    $this->assertSame('/node/1', $tokens->find('css', 'a')->getAttribute('href'));
  }

  /**
   * Tests the edit form of something else that is in the index.
   */
  public function testOtherEntityType(): void {
    \Drupal::configFactory()->getEditable('menu_entity_index.configuration')
      ->set('entity_types', ['node', 'block_content'])
      ->save();
    \Drupal::service('module_installer')->install(['block_content']);
    BlockContentType::create(['id' => 'basic', 'label' => 'Basic'])->save();
    $block = BlockContent::create(['type' => 'basic', 'info' => 'Block']);
    $block->save();
    $this->drupalGet($block->toUrl('edit-form')->toString());
    $this->assertSame(200, $this->getSession()->getStatusCode());
  }

  /**
   * Tests that the form works without the Help module.
   */
  public function testWithoutHelp(): void {
    \Drupal::service('module_installer')->uninstall(['help']);
    $this->createLink($this->createPage('Page'), ['field_catalog_sharepoint' => 1]);
    $this->drupalGet('node/1/edit');
    $this->assertSame(200, $this->getSession()->getStatusCode());
  }

}
