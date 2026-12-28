<?php

/**
 * @file
 * Tokens for the YSE Cascades module.
 */

use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\menu_item_extras\Entity\MenuItemExtrasMenuLinkContent;
use Drupal\menu_link_content\Plugin\Menu\MenuLinkContent;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;

/**
 * Implements hook_token_info_alter().
 *
 * Adds a token type for each field of menu links: "token_catalog_sharepoint"
 * for the field "field_catalog_sharepoint".
 */
function yse_cascades_token_info_alter(&$info) {
  $info['tokens']['menu-link']['content'] = [
    'name' => t('Menu Link Content'),
    'description' => t('The custom menu link, with its fields.'),
    'type' => \Drupal::service('token.entity_mapper')->getTokenTypeForEntityType('menu_link_content'),
  ];

  $bundles = array_keys(\Drupal::service('entity_type.bundle.info')->getBundleInfo('menu_link_content'));
  foreach ($bundles as $bundle) {
    foreach (\Drupal::service('entity_field.manager')->getFieldDefinitions('menu_link_content', $bundle) as $field_name => $definition) {
      $type = str_replace('field_', 'token_', $field_name);
      if ($definition instanceof BaseFieldDefinition || !empty($info['types'][$type])) {
        continue;
      }
      $label = $definition->getLabel();
      $info['types'][$type] = [
        'name' => $label,
        'description' => t('Direct and calculated values'),
        'needs-data' => $type,
        'nested' => TRUE,
      ];
      $info['tokens']['cascades'][$type] = [
        'name' => t('Page @label', ['@label' => $label]),
        'description' => t('Fetched and calculated values on a page'),
        'type' => $type,
      ];
      if (preg_match('/^token_(onestop|catalog|collect|feature|levelup)/', $type)) {
        $info['tokens'][$type]['source'] = [
          'name' => t('Source'),
          'description' => t('The IDs of the pages that the values come from.'),
          'type' => 'array',
        ];
        $info['tokens'][$type]['values'] = [
          'name' => t('Values'),
          'description' => t('The values, or the titles of the menu links.'),
          'type' => 'array',
        ];
      }
      if (str_starts_with($type, 'token_levelup')) {
        $info['tokens'][$type]['levelup'] = [
          'name' => t('Levelup'),
          'description' => t('The nearest levelup page.'),
          'type' => 'levelup',
        ];
      }
    }
  }
}

/**
 * Implements hook_token_info().
 */
function yse_cascades_token_info() {
  $mapper = \Drupal::service('token.entity_mapper');
  return [
    'types' => [
      'cascades' => [
        'name' => t('Cascades'),
        'description' => t('Menu link content in hierarchy'),
      ],
      'levelup' => [
        'name' => t('Levelup'),
        'description' => t('Tokens for arbitrary levelup pages.'),
      ],
    ],
    'tokens' => [
      'cascades' => [
        'stepparents' => [
          'name' => t('Stepparents'),
          'description' => t('The shortcodes or titles of the menu links above, up to the nearest levelup page. Use with join-path.'),
          'type' => 'array',
        ],
        'stepself' => [
          'name' => t('Stepself'),
          'description' => t('The shortcode or title of the menu link of the page.'),
        ],
      ],
      'current-page' => [
        'cascades' => [
          'name' => t('Page cascades'),
          'description' => t('Menu link content in hierarchy'),
          'type' => 'cascades',
        ],
      ],
      'node' => [
        'cascades' => [
          'name' => t('Node cascades'),
          'description' => t('Cascades hierarchy data for this node; usable in views with rendered entity rows.'),
          'type' => 'cascades',
        ],
      ],
      'levelup' => [
        'content' => [
          'name' => t('Content'),
          'description' => t('The menu link of the levelup page.'),
          'type' => $mapper->getTokenTypeForEntityType('menu_link_content'),
        ],
        'mlid' => [
          'name' => t('Menu link ID'),
          'description' => t('The plugin ID of the menu link of the levelup page.'),
        ],
        'node' => [
          'name' => t('Node'),
          'description' => t('The levelup page.'),
          'type' => $mapper->getTokenTypeForEntityType('node'),
        ],
      ],
    ],
  ];
}

/**
 * Implements hook_tokens().
 */
function yse_cascades_tokens($type, array $tokens, array $data, array $options, BubbleableMetadata $bubbleable_metadata) {
  $generate = fn(string $prefix, string $to_type, array $to_data): array => ($found = \Drupal::token()->findWithPrefix($tokens, $prefix))
    ? \Drupal::token()->generate($to_type, $found, $to_data, $options, $bubbleable_metadata)
    : [];

  switch ($type) {
    case 'current-page':
      if (!\Drupal::token()->findWithPrefix($tokens, 'cascades')) {
        return [];
      }
      $bubbleable_metadata->addCacheContexts(['url.path', 'url.site']);
      return $generate('cascades', 'cascades', ['node' => \Drupal::routeMatch()->getParameter('node')]);

    case 'node':
      return empty($data['node']) ? [] : $generate('cascades', 'cascades', ['node' => $data['node']]);

    case 'cascades':
      return _yse_cascades_page_tokens($tokens, $data, $options, $bubbleable_metadata);

    case 'levelup':
      $replacements = [];
      if (!empty($data['lvluplink'])) {
        $replacements += $generate('content', 'menu_link_content', ['menu_link_content' => $data['lvluplink']]);
      }
      $node = !empty($data['nid']) ? Node::load($data['nid']) : NULL;
      if ($node) {
        $replacements += $generate('node', 'node', ['node' => $node]);
      }
      if (!empty($data['mlid']) && isset($tokens['mlid'])) {
        $replacements[$tokens['mlid']] = $data['mlid'];
      }
      return $replacements;

    case 'menu-link':
      $link = $data['menu-link'] ?? NULL;
      if (!$link instanceof MenuLinkContent) {
        return [];
      }
      $entity = \Drupal::service('menu_item_extras.menu_link_tree_handler')->getMenuLinkItemEntity($link);
      return $entity ? $generate('content', 'menu_link_content', ['menu_link_content' => $entity]) : [];
  }

  if (str_starts_with($type, 'token_') && !empty($data[$type]['active_link'])) {
    return _yse_cascades_field_tokens($type, $tokens, $data[$type], $options, $bubbleable_metadata);
  }
  return [];
}

/**
 * Replaces the tokens of the "cascades" type.
 */
function _yse_cascades_page_tokens(array $tokens, array $data, array $options, BubbleableMetadata $bubbleable_metadata): array {
  $node = $data['node'] ?? NULL;
  if (!$node) {
    $bubbleable_metadata->addCacheContexts(['url.path', 'url.site']);
    $node = \Drupal::routeMatch()->getParameter('node');
  }
  if (!$node instanceof NodeInterface) {
    return [];
  }
  $defaults = \Drupal::service('yse_cascades.nodeform_utils')->getMenuLinkDefaults($node);
  $link = empty($defaults['entity_id']) ? NULL : MenuItemExtrasMenuLinkContent::load($defaults['entity_id']);
  if (!$link) {
    return [];
  }
  // Saving or moving any link of the menu clears this cache tag.
  $bubbleable_metadata->addCacheTags(['config:system.menu.' . $link->getMenuName()]);
  // This trail does not depend on the current page, unlike the one from the
  // menu.active_trail service, so it also works for nodes in a view.
  $trail = \Drupal::service('plugin.manager.menu.link')->getParentIds($link->getPluginId());

  $token_service = \Drupal::token();
  $replacements = [];
  $types = [];
  foreach (array_keys($tokens) as $name) {
    $type = explode(':', $name)[0];
    if (str_starts_with($type, 'token_')) {
      $types[$type] = $type;
    }
  }
  foreach ($types as $type) {
    $replacements += $token_service->generate($type, $token_service->findWithPrefix($tokens, $type), [
      $type => ['active_link' => $link, 'active_trail' => $trail],
    ], $options, $bubbleable_metadata);
  }

  $tree_utils = \Drupal::service('yse_cascades.tree_utils');
  if (isset($tokens['stepself'])) {
    $replacements[$tokens['stepself']] = $tree_utils->getStepSelf($link);
  }
  if ($found = $token_service->findWithPrefix($tokens, 'stepparents')) {
    if ($parents = $tree_utils->getStepParents($link, $trail)) {
      $replacements += $token_service->generate('array', $found, ['array' => $parents], $options, $bubbleable_metadata);
    }
  }
  return $replacements;
}

/**
 * Replaces the tokens of one field, such as "token_catalog_sharepoint".
 */
function _yse_cascades_field_tokens(string $type, array $tokens, array $data, array $options, BubbleableMetadata $bubbleable_metadata): array {
  $field_name = str_replace('token_', 'field_', $type);
  $harvest = \Drupal::service('yse_cascades.tree_utils')
    ->harvestMenuLinkContentExtras($data['active_link']->getPluginId(), $data['active_trail'], $field_name);
  $result = $harvest[$field_name] ?? NULL;
  if (!$result) {
    return [];
  }

  $token_service = \Drupal::token();
  $replacements = [];
  foreach (['source' => 'source_nodes', 'values' => 'value_string', 'objects' => 'value_object'] as $name => $key) {
    if (empty($result[$key])) {
      continue;
    }
    if (isset($tokens[$name]) && $name !== 'objects') {
      $replacements[$tokens[$name]] = token_render_array($result[$key], $options);
    }
    if ($found = $token_service->findWithPrefix($tokens, $name)) {
      $replacements += $token_service->generate('array', $found, ['array' => $result[$key]], $options, $bubbleable_metadata);
    }
  }

  if ($result['technique'] === 'levelup' && !empty($result['value_object'])) {
    $link = reset($result['value_object']);
    $nid = $result['source_nodes'] ? reset($result['source_nodes']) : NULL;
    if (isset($tokens['levelup']) && $nid) {
      $replacements[$tokens['levelup']] = $nid;
    }
    if ($found = $token_service->findWithPrefix($tokens, 'levelup')) {
      $replacements += $token_service->generate('levelup', $found, [
        'lvluplink' => $link,
        'nid' => $nid,
        'mlid' => $link->getPluginId(),
      ], $options, $bubbleable_metadata);
    }
  }
  return $replacements;
}
