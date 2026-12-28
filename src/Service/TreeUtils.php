<?php

namespace Drupal\yse_cascades\Service;

use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Menu\MenuLinkManagerInterface;
use Drupal\menu_item_extras\Service\MenuLinkTreeHandlerInterface;
use Drupal\menu_link_content\MenuLinkContentInterface;
use Drupal\pathauto\AliasCleanerInterface;

/**
 * Collects values from the fields of menu links, going up the hierarchy.
 *
 * The name of a field tells what to do with it. In the results, each field has:
 * - technique: the behavior, such as "catalog".
 * - field_name: the name of the field.
 * - source_nodes: the IDs of the nodes that the menu links go to.
 * - value_string: titles of menu links, or values of the field.
 * - value_object: node IDs, field values or, for levelup, the menu link.
 * The last three are NULL, or arrays keyed by the plugin ID of the menu link.
 */
class TreeUtils {

  /**
   * The behaviors that go up the hierarchy, keyed by the start of field names.
   */
  protected const array TECHNIQUES = [
    'field_onestop' => 'onestop',
    'field_catalog' => 'catalog',
    'field_collect' => 'collect',
    'field_levelup' => 'levelup',
    'field_path_shortcode' => 'swapout',
  ];

  public function __construct(
    protected MenuLinkManagerInterface $menuLinkManager,
    protected MenuLinkTreeHandlerInterface $menuLinkTreeHandler,
    protected AliasCleanerInterface $aliasCleaner,
  ) {}

  /**
   * Collects the values of all special fields of a menu link.
   *
   * @param string $plugin_id
   *   The plugin ID of the menu link.
   * @param string[]|null $ancestors
   *   The plugin IDs of the link and its ancestors, nearest first.
   * @param string|null $only_field
   *   The name of the only field to collect.
   *
   * @return array
   *   The results, keyed by field name.
   */
  public function harvestMenuLinkContentExtras(string $plugin_id, ?array $ancestors = NULL, ?string $only_field = NULL): array {
    $plugin = $this->menuLinkManager->createInstance($plugin_id);
    $link = $this->menuLinkTreeHandler->getMenuLinkItemEntity($plugin);
    $ancestors ??= $this->menuLinkManager->getParentIds($plugin_id);
    $results = [];
    foreach ($link->getFieldDefinitions() as $field_name => $definition) {
      if ($definition instanceof BaseFieldDefinition || ($only_field && $only_field !== $field_name)) {
        continue;
      }
      // A feature only counts on the link itself.
      if (str_starts_with($field_name, 'field_feature') && !empty($link->get($field_name)->getString())) {
        $results[$field_name] = [
          'technique' => 'feature',
          'field_name' => $field_name,
          'source_nodes' => array_filter([$plugin->getRouteParameters()['node'] ?? NULL]),
          'value_string' => [$link->get($field_name)->getString()],
          'value_object' => $link->get($field_name)->getValue(),
        ];
      }
      foreach (self::TECHNIQUES as $prefix => $technique) {
        if ($technique === 'swapout' ? $field_name === $prefix : str_starts_with($field_name, $prefix)) {
          $results[$field_name] = $this->climbAndGather($ancestors, $technique, $field_name);
        }
      }
    }
    return $results;
  }

  /**
   * Collects the values of one field.
   *
   * @param string[] $plugin_ids
   *   The plugin IDs of the menu links, nearest first.
   * @param string $technique
   *   One of "onestop", "catalog", "collect", "levelup" and "swapout".
   * @param string $field_name
   *   The name of the field.
   *
   * @return array
   *   The result, as described for this class.
   */
  public function climbAndGather(array $plugin_ids, string $technique, string $field_name): array {
    $result = [
      'technique' => $technique,
      'field_name' => $field_name,
      'source_nodes' => NULL,
      'value_string' => NULL,
      'value_object' => NULL,
    ];
    foreach ($plugin_ids as $plugin_id) {
      $plugin = $this->menuLinkManager->createInstance($plugin_id);
      $link = $this->menuLinkTreeHandler->getMenuLinkItemEntity($plugin);
      if (!$link?->hasField($field_name)) {
        continue;
      }
      // Skip empty values, including 0 for boolean fields. Only swapout uses
      // them: it falls back to the title.
      $value = $link->get($field_name)->getString();
      if (empty($value) && $technique !== 'swapout') {
        continue;
      }
      $use_value = $technique === 'collect' || ($technique === 'swapout' && !empty($value));
      $result['value_string'][$plugin_id] = $use_value ? $value : $link->getTitle();
      // Links to other things than nodes have no node ID.
      $nid = $plugin->getRouteParameters()['node'] ?? NULL;
      if ($nid) {
        $result['source_nodes'][$plugin_id] = $nid;
      }
      switch ($technique) {
        case 'catalog':
          $result['value_object'][$plugin_id] = $nid;
          break;

        case 'collect':
          $result['value_object'][$plugin_id] = $link->get($field_name)->getValue();
          break;

        // These two end at the first positive value.
        case 'onestop':
          $result['value_object'][$plugin_id] = $nid;
          break 2;

        case 'levelup':
          $result['value_object'][$plugin_id] = $link;
          break 2;
      }
    }
    return $result;
  }

  /**
   * Gets the part of the path for a menu link itself.
   *
   * @param \Drupal\menu_link_content\MenuLinkContentInterface $link
   *   The menu link.
   *
   * @return string
   *   The shortcode or, if it has none, the title, cleaned for use in a path.
   */
  public function getStepSelf(MenuLinkContentInterface $link): string {
    return $this->aliasCleaner->cleanString($this->getValue($link, 'field_path_shortcode') ?: $link->getTitle());
  }

  /**
   * Gets the parts of the path that come before the one of a menu link.
   *
   * They end at the nearest levelup link, whose prefix comes first.
   *
   * @param \Drupal\menu_link_content\MenuLinkContentInterface $link
   *   The menu link.
   * @param string[] $trail
   *   The plugin IDs of the link and its ancestors, nearest first.
   *
   * @return string[]
   *   The parts, the highest first. They have not been cleaned.
   */
  public function getStepParents(MenuLinkContentInterface $link, array $trail): array {
    // For now, only one levelup field per menu is supported.
    $levelup = NULL;
    foreach (array_keys($link->getFieldDefinitions()) as $field_name) {
      if (str_starts_with($field_name, 'field_levelup')) {
        $found = $this->climbAndGather($trail, 'levelup', $field_name)['value_object'];
        $levelup = $found ? reset($found) : NULL;
        break;
      }
    }
    $prefix = $levelup ? $this->getValue($levelup, 'field_path_prefix') : '';
    $prefix = $prefix === '' ? [] : ['stepparents_prefix' => $prefix];
    if ($levelup?->getPluginId() === $link->getPluginId()) {
      return $prefix;
    }

    $steps = $this->climbAndGather($trail, 'swapout', 'field_path_shortcode')['value_string'] ?? [];
    unset($steps[$link->getPluginId()]);
    $parents = [];
    foreach ($steps as $plugin_id => $step) {
      $parents = [$plugin_id => $step] + $parents;
      if ($plugin_id === $levelup?->getPluginId()) {
        return $prefix + $parents;
      }
    }
    return $parents;
  }

  /**
   * Gets the value of a field that not every menu has.
   */
  protected function getValue(MenuLinkContentInterface $link, string $field_name): string {
    return $link->hasField($field_name) ? $link->get($field_name)->getString() : '';
  }

}
