<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_cascades\Kernel;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the tokens that build paths.
 */
#[Group('yse_cascades')]
#[RunTestsInSeparateProcesses]
class PathTokenTest extends TokenTestBase {

  /**
   * Tests the tokens that build paths.
   */
  public function testPathTokens(): void {
    $path = '[node:cascades:stepparents:join-path]/[node:cascades:stepself]';
    $expected = [
      'Leaf' => 'prefix/section/chapter-link/leaf-link',
      'Chapter' => 'prefix/section/chapter-link',
      'Section' => 'prefix/section',
      'Top' => 'top-prefix/top',
    ];
    foreach ($expected as $title => $alias) {
      $this->assertSame($alias, \Drupal::token()->replacePlain($path, ['node' => $this->pages[$title]]));
    }
  }

  /**
   * Tests a hierarchy with a link that does not go to a page.
   */
  public function testExternalParent(): void {
    $this->links['External'] = $this->createLink($this->pages['Top'], [
      'title' => 'External',
      'link' => ['uri' => 'https://example.com'],
      'parent' => $this->links['Section']->getPluginId(),
      'field_catalog_sharepoint' => 1,
    ]);
    $this->addPage('Under', 'External');
    $under = $this->pages['Under'];
    $this->assertSame('External, Section link, Top link', $this->token('token_catalog_sharepoint:values:join:, ', $under));
    $this->assertSame($this->pages['Section']->id() . '-' . $this->pages['Top']->id(), $this->token('token_catalog_sharepoint:source:join:-', $under));
    $this->assertSame('prefix/section/external', $this->token('stepparents:join-path', $under));
  }

  /**
   * Tests a menu whose links have none of the special fields.
   */
  public function testPlainMenu(): void {
    $page = $this->createPage('Footer page');
    $this->createLink($page, ['menu_name' => 'footer']);
    $this->allowMenus(['main', 'footer']);
    $this->assertSame('footer-page-link', $this->token('stepself', $page));
    $this->assertSame('', \Drupal::token()->replacePlain('[node:cascades:stepparents:join-path]', ['node' => $page], ['clear' => TRUE]));
  }

  /**
   * Tests a levelup link without a prefix or shortcode.
   */
  public function testLevelupWithoutPrefix(): void {
    $this->links['Section']->set('field_path_prefix', NULL)->set('field_path_shortcode', NULL)->save();
    $this->assertSame('section-link/chapter-link', $this->token('stepparents:join-path', $this->pages['Leaf']));
  }

  /**
   * Tests a page without a menu link.
   */
  public function testPageWithoutLink(): void {
    $page = $this->createPage('Loose');
    $this->assertSame('[node:cascades:stepself]', $this->token('stepself', $page));
    $this->assertSame('', \Drupal::token()->replacePlain('[node:cascades:stepself]', ['node' => $page], ['clear' => TRUE]));
  }

}
