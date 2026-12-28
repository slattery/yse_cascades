<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_cascades\Kernel;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Render\BubbleableMetadata;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the tokens that take values from the hierarchy.
 */
#[Group('yse_cascades')]
#[RunTestsInSeparateProcesses]
class FieldTokenTest extends TokenTestBase {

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
   * Tests tokens that give a list, without anything after "values".
   */
  public function testWholeList(): void {
    $this->assertSame('three, two, one', $this->token('token_collect_nice:values', $this->pages['Leaf']));
    $this->assertSame($this->pages['Section']->id() . ', ' . $this->pages['Top']->id(), $this->token('token_catalog_sharepoint:source', $this->pages['Leaf']));
  }

  /**
   * Tests that results are cached until a link in the menu changes.
   */
  public function testCacheability(): void {
    $metadata = new BubbleableMetadata();
    \Drupal::token()->replacePlain('[node:cascades:token_levelup_homenode:levelup:mlid] [node:cascades:stepself]', ['node' => $this->pages['Leaf']], [], $metadata);
    $this->assertSame(Cache::PERMANENT, $metadata->getCacheMaxAge());
    $this->assertContains('config:system.menu.main', $metadata->getCacheTags());
  }

  /**
   * Tests the tokens for menu links.
   */
  public function testMenuLinkContentToken(): void {
    $link = \Drupal::service('plugin.manager.menu.link')->createInstance($this->links['Section']->getPluginId());
    $this->assertSame('section', \Drupal::token()->replacePlain('[menu-link:content:field_path_shortcode]', ['menu-link' => $link]));
  }

}
