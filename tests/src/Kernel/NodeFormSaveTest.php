<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_cascades\Kernel;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests saving menu link fields on the node form.
 */
#[Group('yse_cascades')]
#[RunTestsInSeparateProcesses]
class NodeFormSaveTest extends NodeFormTestBase {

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
   * Tests a link without a title, which core gives the title of the page.
   */
  public function testEmptyTitle(): void {
    $this->sendForm('node/add/page', [
      'title[0][value]' => 'Page',
      'menu[enabled]' => 1,
      self::SHORTCODE => 'short',
    ]);
    $link = $this->onlyLink();
    $this->assertSame('Page', $link->label());
    $this->assertSame('main', $link->bundle());
    $this->assertSame('short', $link->get('field_path_shortcode')->value);
  }

}
