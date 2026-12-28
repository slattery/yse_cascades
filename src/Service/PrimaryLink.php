<?php

declare(strict_types=1);

namespace Drupal\yse_cascades\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\menu_link_content\MenuLinkContentInterface;
use Drupal\node\NodeInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Keeps one primary menu link for each node that has menu links.
 *
 * The link that was last saved as primary wins, and the others are cleared.
 */
class PrimaryLink {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected NodeFormUtils $nodeFormUtils,
    #[Autowire(service: 'logger.channel.yse_cascades')]
    protected LoggerInterface $logger,
  ) {}

  /**
   * Gets the URIs with which a menu link can point to a node.
   *
   * The second one is for links that were created with a draft: core replaces
   * it when the node is published.
   *
   * @return string[]
   *   The URIs.
   */
  public static function getUris(int|string $nid): array {
    return ["entity:node/$nid", "internal:/node/$nid/latest"];
  }

  /**
   * Sets the flag of a link that is about to be saved.
   *
   * A link that is not primary becomes it if no other link to the node is.
   */
  public function setDefault(MenuLinkContentInterface $link): void {
    $nid = $this->getNodeId($link);
    if ($nid && !$link->get('primary')->value) {
      $link->set('primary', !$this->getOtherPrimaryIds($link, $nid));
    }
  }

  /**
   * Clears the flag of the other links to the node, if this one is primary.
   *
   * This can't loop: the links that it saves are not primary, and because this
   * one is already stored as primary, they stay that way.
   */
  public function clearOthers(MenuLinkContentInterface $link): void {
    $nid = $this->getNodeId($link);
    // A pending revision does not change which link is primary.
    if (!$nid || !$link->isDefaultRevision() || !$link->get('primary')->value) {
      return;
    }
    $storage = $this->entityTypeManager->getStorage('menu_link_content');
    foreach ($storage->loadMultiple($this->getOtherPrimaryIds($link, $nid)) as $other) {
      $other->set('primary', FALSE)->save();
      $this->logger->notice('The primary menu link of node @nid is now @new instead of @old.', [
        '@nid' => $nid,
        '@new' => $link->id(),
        '@old' => $other->id(),
      ]);
    }
  }

  /**
   * Gives every node with menu links exactly one primary link.
   *
   * Nodes keep the link that they use now: the one on the node form, which is
   * also the one for tokens.
   *
   * @return int
   *   The number of nodes that did not have exactly one primary link.
   */
  public function repair(): int {
    $storage = $this->entityTypeManager->getStorage('menu_link_content');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('link.uri', '%node/%', 'LIKE')
      ->sort('id')
      ->execute();
    $links = $primary = [];
    foreach (array_chunk($ids, 50) as $chunk) {
      foreach ($storage->loadMultiple($chunk) as $id => $link) {
        $nid = $this->getNodeId($link);
        if (!$nid) {
          continue;
        }
        $links[$nid][] = (int) $id;
        if ($link->get('primary')->value) {
          $primary[$nid][] = (int) $id;
        }
      }
      $storage->resetCache($chunk);
    }

    $repaired = 0;
    foreach ($links as $nid => $candidates) {
      if (count($primary[$nid] ?? []) === 1) {
        continue;
      }
      $candidates = $primary[$nid] ?? $candidates;
      $node = $this->entityTypeManager->getStorage('node')->load($nid);
      $defaults = $node instanceof NodeInterface ? $this->nodeFormUtils->get_menu_link_defaults($node) : NULL;
      $current = (int) ($defaults['entity_id'] ?? 0);
      $id = in_array($current, $candidates, TRUE) ? $current : reset($candidates);
      // Saving it clears the others.
      $storage->load($id)->set('primary', TRUE)->save();
      $repaired++;
    }
    return $repaired;
  }

  /**
   * Gets the ID of the node that a link points to.
   */
  protected function getNodeId(MenuLinkContentInterface $link): ?string {
    $uri = $link->hasField('primary') ? (string) $link->get('link')->uri : '';
    // These are the URIs from getUris().
    return preg_match('~^(?|entity:node/(\d+)|internal:/node/(\d+)/latest)$~', $uri, $matches) ? $matches[1] : NULL;
  }

  /**
   * Gets the IDs of the other primary links to a node.
   */
  protected function getOtherPrimaryIds(MenuLinkContentInterface $link, string $nid): array {
    $query = $this->entityTypeManager->getStorage('menu_link_content')->getQuery()
      ->accessCheck(FALSE)
      ->condition('link.uri', self::getUris($nid), 'IN')
      ->condition('primary', 1);
    if (!$link->isNew()) {
      $query->condition('id', $link->id(), '<>');
    }
    return $query->execute();
  }

}
