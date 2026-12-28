<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_cascades\Kernel;

use Drupal\node\NodeInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the tokens on a hierarchy of three pages.
 */
#[Group('yse_cascades')]
#[RunTestsInSeparateProcesses]
class TokenTest extends CascadesKernelTestBase {

  /**
   * The pages, keyed by title.
   *
   * @var \Drupal\node\NodeInterface[]
   */
  protected array $pages = [];

  /**
   * The menu links, keyed by the title of their page.
   *
   * @var \Drupal\menu_link_content\MenuLinkContentInterface[]
   */
  protected array $links = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->addLinkField('field_onestop_nice', 'boolean');
    $this->addLinkField('field_collect_nice', 'string');
    $this->addLinkField('field_feature_nice', 'string');
    \Drupal::token()->resetInfo();
    $this->addPage('Top', NULL, [
      'field_levelup_homenode' => 1,
      'field_onestop_nice' => 1,
      'field_catalog_sharepoint' => 1,
      'field_collect_nice' => 'one',
      'field_path_prefix' => 'top-prefix',
      'field_path_shortcode' => 'top',
    ]);
    $this->addPage('Section', 'Top', [
      'field_levelup_homenode' => 1,
      'field_onestop_nice' => 1,
      'field_catalog_sharepoint' => 1,
      'field_collect_nice' => 'two',
      'field_path_prefix' => 'prefix',
      'field_path_shortcode' => 'section',
    ]);
    $this->addPage('Chapter', 'Section');
    $this->addPage('Leaf', 'Chapter', [
      'field_collect_nice' => 'three',
      'field_feature_nice' => 'spalding',
    ]);
  }

  /**
   * Creates a page with a menu link.
   */
  protected function addPage(string $title, ?string $parent, array $values = []): void {
    $this->pages[$title] = $this->createPage($title);
    if ($parent) {
      $values['parent'] = $this->links[$parent]->getPluginId();
    }
    $this->links[$title] = $this->createLink($this->pages[$title], $values);
  }

  /**
   * Replaces one cascades token for a node.
   */
  protected function token(string $token, NodeInterface $node): string {
    return \Drupal::token()->replacePlain("[node:cascades:$token]", ['node' => $node]);
  }

  /**
   * Tests the tokens that collect values up the hierarchy.
   */
  public function testFieldTokens(): void {
    $leaf = $this->pages['Leaf'];
    $section = $this->pages['Section']->id();
    $top = $this->pages['Top']->id();

    $this->assertSame('Section link', $this->token('token_onestop_nice:values:first', $leaf));
    $this->assertSame($section, $this->token('token_onestop_nice:source:first', $leaf));
    // Onestop and levelup end at the first positive value, the others go on.
    $this->assertSame($section, $this->token('token_onestop_nice:source:join:-', $leaf));
    $this->assertSame($section, $this->token('token_levelup_homenode:source:join:-', $leaf));
    $this->assertSame('Section link-Top link', $this->token('token_catalog_sharepoint:values:join:-', $leaf));
    $this->assertSame("$section-$top", $this->token('token_catalog_sharepoint:source:join:-', $leaf));
    $this->assertSame('three-two-one', $this->token('token_collect_nice:values:join:-', $leaf));
    $this->assertSame('spalding', $this->token('token_feature_nice:values:first', $leaf));
    // A feature only counts on the link of the page itself.
    $this->assertSame('[node:cascades:token_feature_nice:values:first]', $this->token('token_feature_nice:values:first', $this->pages['Chapter']));
  }

  /**
   * Tests the tokens that lead to the nearest levelup page.
   */
  public function testLevelupTokens(): void {
    $leaf = $this->pages['Leaf'];
    $this->assertSame($this->pages['Section']->id(), $this->token('token_levelup_homenode:levelup', $leaf));
    $this->assertSame('Section', $this->token('token_levelup_homenode:levelup:node:title', $leaf));
    $this->assertSame('Section link', $this->token('token_levelup_homenode:levelup:content:title', $leaf));
    $this->assertSame($this->links['Section']->getPluginId(), $this->token('token_levelup_homenode:levelup:mlid', $leaf));
  }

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
   * Tests a page without a menu link.
   */
  public function testPageWithoutLink(): void {
    $page = $this->createPage('Loose');
    $this->assertSame('[node:cascades:stepself]', $this->token('stepself', $page));
    $this->assertSame('', \Drupal::token()->replacePlain('[node:cascades:stepself]', ['node' => $page], ['clear' => TRUE]));
  }

  /**
   * Tests the tokens for menu links.
   */
  public function testMenuLinkContentToken(): void {
    $link = \Drupal::service('plugin.manager.menu.link')->createInstance($this->links['Section']->getPluginId());
    $this->assertSame('section', \Drupal::token()->replacePlain('[menu-link:content:field_path_shortcode]', ['menu-link' => $link]));
  }

}
