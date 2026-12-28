<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_cascades\Kernel;

use Drupal\node\NodeInterface;

/**
 * Sets up a hierarchy of four pages for the token tests.
 */
abstract class TokenTestBase extends CascadesKernelTestBase {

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

}
