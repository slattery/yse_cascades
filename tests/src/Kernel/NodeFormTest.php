<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_cascades\Kernel;

use Drupal\menu_link_content\MenuLinkContentInterface;
use Drupal\node\Entity\NodeType;
use Drupal\system\Entity\Menu;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the menu link fields on the node form.
 */
#[Group('yse_cascades')]
#[RunTestsInSeparateProcesses]
class NodeFormTest extends CascadesKernelTestBase {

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
    NodeType::load('page')
      ->setThirdPartySetting('menu_ui', 'available_menus', ['main', 'other', 'plain'])
      ->setThirdPartySetting('menu_ui', 'parent', 'main:')
      ->save();
  }

  /**
   * Loads the only menu link of the site.
   */
  protected function onlyLink(): MenuLinkContentInterface {
    $links = \Drupal::entityTypeManager()->getStorage('menu_link_content')->loadMultiple();
    $this->assertCount(1, $links);
    return reset($links);
  }

  /**
   * Tests adding, changing and removing the link of a page.
   */
  public function testSave(): void {
    $this->sendForm('node/add/page', [
      'title[0][value]' => 'Page',
      'menu[enabled]' => 1,
      'menu[title]' => 'Link',
      self::SHORTCODE => 'short',
    ]);
    $link = $this->onlyLink();
    $this->assertSame('Link', $link->label());
    $this->assertSame('main', $link->bundle());
    $this->assertSame('short', $link->get('field_path_shortcode')->value);
    $this->assertSame('1', $link->get('primary')->value);

    $this->sendForm('node/1/edit', [
      self::SHORTCODE => 'changed',
      'menu[extra][field_catalog_sharepoint][value]' => 1,
    ]);
    $link = $this->onlyLink();
    $this->assertSame('changed', $link->get('field_path_shortcode')->value);
    $this->assertSame('1', $link->get('field_catalog_sharepoint')->value);

    $this->sendForm('node/1/edit', ['menu[enabled]' => NULL]);
    $this->assertCount(0, \Drupal::entityTypeManager()->getStorage('menu_link_content')->loadMultiple());
  }

  /**
   * Tests a link that core created together with a draft.
   */
  public function testDraftLink(): void {
    $this->createLink($this->createPage('Page'), ['link' => ['uri' => 'internal:/node/1/latest']]);
    $this->drupalGet('node/1/edit');
    $this->assertTrue($this->getSession()->getPage()->findField('menu[enabled]')->isChecked());
    $this->sendForm('node/1/edit', [self::SHORTCODE => 'short']);
    $link = $this->onlyLink();
    $this->assertSame('entity:node/1', $link->get('link')->uri);
    $this->assertSame('short', $link->get('field_path_shortcode')->value);
  }

  /**
   * Tests moving the link to another menu.
   */
  public function testChangeMenu(): void {
    $this->createLink($this->createPage('Page'), ['field_path_shortcode' => 'short']);
    $this->sendForm('node/1/edit', ['menu[menu_parent]' => 'other:', self::SHORTCODE => 'moved']);
    $link = $this->onlyLink();
    $this->assertSame('other', $link->bundle());
    $this->assertSame('moved', $link->get('field_path_shortcode')->value);
  }

  /**
   * Tests that choosing another menu replaces the fields in the form.
   */
  public function testRefresh(): void {
    $this->createLink($this->createPage('Page'), ['field_path_shortcode' => 'short']);
    $trigger = ['_triggering_element_name' => 'menu[menu_parent]', '_drupal_ajax' => 1];
    $query = ['ajax_form' => 1, '_wrapper_format' => 'drupal_ajax'];

    $commands = json_decode($this->sendForm('node/1/edit', ['menu[menu_parent]' => 'other:'], $trigger, $query), TRUE);
    $html = implode('', array_column($commands, 'data'));
    $this->assertStringContainsString('id="edit-menu-extra"', $html);
    $this->assertMatchesRegularExpression('/name="menu\[extra\]\[field_path_shortcode\]\[0\]\[value\]"[^>]* value="short"/', $html);
    // The other menu does not have this field.
    $this->assertStringNotContainsString('field_levelup_homenode', $html);

    $commands = json_decode($this->sendForm('node/1/edit', ['menu[menu_parent]' => 'plain:'], $trigger, $query), TRUE);
    $html = implode('', array_column($commands, 'data'));
    $this->assertStringContainsString('id="edit-menu-extra"', $html);
    $this->assertStringNotContainsString('field_', $html);
  }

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
    $this->assertStringContainsString('catalog Page link', $tokens->getText());
    $this->assertSame('/node/1', $tokens->find('css', 'a')->getAttribute('href'));
  }

  /**
   * Tests a content type that can't be placed in a menu.
   */
  public function testNoMenus(): void {
    NodeType::load('page')->setThirdPartySetting('menu_ui', 'available_menus', [])->save();
    $this->createLink($this->createPage('Page'));
    foreach (['node/1/edit', 'node/add/page'] as $path) {
      $this->drupalGet($path);
      $this->assertSame(200, $this->getSession()->getStatusCode());
      $this->assertNull($this->getSession()->getPage()->findField('menu[enabled]'));
    }
  }

}
