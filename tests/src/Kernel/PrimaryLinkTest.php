<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_cascades\Kernel;

use Drupal\menu_link_content\MenuLinkContentInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that a node with menu links has exactly one primary link.
 */
#[Group('yse_cascades')]
#[RunTestsInSeparateProcesses]
class PrimaryLinkTest extends CascadesKernelTestBase {

  /**
   * Asserts which links are primary.
   *
   * @param int[] $expected
   *   For each link, 1 if it should be primary.
   * @param \Drupal\menu_link_content\MenuLinkContentInterface[] $links
   *   The links.
   */
  protected function assertPrimary(array $expected, array $links): void {
    $this->assertSame($expected, array_map(fn(MenuLinkContentInterface $link) => (int) $this->isPrimary($link), $links));
  }

  /**
   * Loads a link as it is stored.
   */
  protected function reload(MenuLinkContentInterface $link): MenuLinkContentInterface {
    return \Drupal::entityTypeManager()->getStorage('menu_link_content')->loadUnchanged($link->id());
  }

  /**
   * Tests creating, moving and clearing the primary link.
   */
  public function testMovePrimary(): void {
    $page = $this->createPage('Page');
    $other_page = $this->createPage('Other');
    $first = $this->createLink($page);
    $second = $this->createLink($page);
    $other = $this->createLink($other_page);
    $links = [$first, $second, $other];
    $this->assertPrimary([1, 0, 1], $links);

    $this->reload($second)->set('primary', TRUE)->save();
    $this->assertPrimary([0, 1, 1], $links);
    $this->assertEquals($second->id(), \Drupal::service('yse_cascades.nodeform_utils')->get_menu_link_defaults($page)['entity_id']);

    // Another save of a link that is not primary changes nothing.
    $this->reload($first)->set('title', 'Changed')->save();
    $this->assertPrimary([0, 1, 1], $links);

    // The only primary link stays primary.
    $this->reload($second)->set('primary', FALSE)->save();
    $this->assertPrimary([0, 1, 1], $links);

    // A new link can take over.
    $links[] = $this->createLink($page, ['primary' => TRUE]);
    $this->assertPrimary([0, 0, 1, 1], $links);
  }

  /**
   * Tests a primary link that is changed to go to another page.
   */
  public function testChangeTarget(): void {
    $first = $this->createLink($this->createPage('Page'));
    $second = $this->createLink($this->createPage('Other'));
    $this->reload($first)->set('link', ['uri' => 'entity:node/2'])->save();
    $this->assertPrimary([1, 0], [$first, $second]);
  }

  /**
   * Tests that a pending revision does not change the other links.
   */
  public function testPendingRevision(): void {
    $page = $this->createPage('Page');
    $first = $this->createLink($page);
    $second = $this->createLink($page);
    $draft = $this->reload($second);
    $draft->setNewRevision();
    $draft->isDefaultRevision(FALSE);
    $draft->set('primary', TRUE)->save();
    $this->assertPrimary([1, 0], [$first, $second]);
  }

  /**
   * Tests links that do not go to a node.
   */
  public function testOtherLinks(): void {
    $page = $this->createPage('Page');
    foreach (['https://example.com', 'internal:/', 'route:<nolink>', 'entity:user/1'] as $uri) {
      $this->assertFalse($this->isPrimary($this->createLink($page, ['link' => ['uri' => $uri]])), $uri);
    }
  }

  /**
   * Tests the update for sites with no primary link, or more than one.
   */
  public function testRepair(): void {
    $links = [];
    foreach (['None', 'Two', 'Good'] as $title) {
      $page = $this->createPage($title);
      $links[] = $this->createLink($page, ['menu_name' => 'footer']);
      $links[] = $this->createLink($page);
      $links[] = $this->createLink($page);
    }
    $links[] = $this->createLink($page, ['link' => ['uri' => 'https://example.com/node/1']]);
    // Store what version 2 could leave behind.
    foreach ([NULL, NULL, NULL, 0, 1, 1, 0, 0, 1, NULL] as $i => $value) {
      \Drupal::database()->update('menu_link_content_data')
        ->fields(['primary' => $value])
        ->condition('id', $links[$i]->id())
        ->execute();
    }
    \Drupal::entityTypeManager()->getStorage('menu_link_content')->resetCache();
    $current = [];
    foreach ([1, 2, 3] as $nid) {
      $page = \Drupal::entityTypeManager()->getStorage('node')->load($nid);
      $current[] = \Drupal::service('yse_cascades.nodeform_utils')->get_menu_link_defaults($page)['entity_id'];
    }

    \Drupal::moduleHandler()->loadInclude('yse_cascades', 'post_update.php');
    $this->assertSame('Pages whose primary menu link was set: 2', (string) yse_cascades_post_update_single_primary());

    $this->assertPrimary([0, 1, 0, 0, 1, 0, 0, 0, 1, 0], $links);
    // The pages still use the same link.
    foreach ($current as $i => $id) {
      $page = \Drupal::entityTypeManager()->getStorage('node')->load($i + 1);
      $this->assertSame($id, \Drupal::service('yse_cascades.nodeform_utils')->get_menu_link_defaults($page)['entity_id']);
    }
    $this->assertSame('Pages whose primary menu link was set: 0', (string) yse_cascades_post_update_single_primary());
  }

}
