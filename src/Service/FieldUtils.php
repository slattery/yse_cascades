<?php

namespace Drupal\yse_cascades\Service;

use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\TranslatableInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;
use Drupal\menu_entity_index\TrackerInterface;
use Drupal\menu_link_content\MenuLinkContentInterface;
use Drupal\node\NodeInterface;

/**
 * Defines the primary field, and adds two reports to entity forms.
 */
class FieldUtils {

  use StringTranslationTrait;

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected TrackerInterface $tracker,
    protected NodeFormUtils $nodeFormUtils,
    protected TreeUtils $treeUtils,
    protected Connection $connection,
    protected AccountInterface $currentUser,
    protected ModuleHandlerInterface $moduleHandler,
    TranslationInterface $string_translation,
  ) {
    $this->setStringTranslation($string_translation);
  }

  /**
   * Gets the definition of the "primary" base field of menu links.
   *
   * This is static because hook_entity_base_field_info() needs it: creating
   * this service there also creates the Menu Entity Index tracker, which can
   * rebuild the router and query menu links before their fields are known.
   *
   * @return \Drupal\Core\Field\BaseFieldDefinition
   *   The field definition.
   */
  public static function getPrimaryFieldDefinition() {
    return BaseFieldDefinition::create('boolean')
      ->setLabel(new TranslatableMarkup('Primary'))
      ->setName('primary')
      ->setTargetEntityTypeId('menu_link_content')
      ->setTargetBundle(NULL)
      ->setProvider('yse_cascades')
      ->setDescription(new TranslatableMarkup('This exclusive flag governs which menu link item loads in a nodeform.'))
      ->setDisplayOptions('view', [
        'label' => 'hidden',
        'region' => 'hidden',
        'type' => 'boolean',
        'weight' => 0,
      ])
      ->setDisplayConfigurable('view', FALSE)
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'settings' => [
          'display_label' => TRUE,
        ],
        'weight' => 3,
      ])
      ->setCardinality(1)
      ->setDisplayConfigurable('form', TRUE);
  }

  /**
   * Gets the extra fields, for hook_entity_extra_field_info().
   *
   * @return array
   *   The report on tokens, for the entity types in the menu entity index. The
   *   index adds the one on menu links itself.
   */
  public function getEntityExtraFieldInfo(): array {
    $extra = [];
    foreach ($this->tracker->getTrackedEntityTypes() as $entity_type_id) {
      $bundle_type = $this->entityTypeManager->getDefinition($entity_type_id)->getBundleEntityType();
      $bundles = $bundle_type ? array_keys($this->entityTypeManager->getStorage($bundle_type)->loadMultiple()) : [$entity_type_id];
      foreach ($bundles as $bundle) {
        $extra[$entity_type_id][$bundle]['form']['cascades_for_node'] = [
          'label' => $this->t('Inheritance Node List'),
          'description' => $this->t('Lists nodes that this node can get values from.'),
          'visible' => FALSE,
        ];
      }
    }
    return $extra;
  }

  /**
   * Adds the reports to the edit forms of entities, for hook_form_alter().
   *
   * @param array $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function entityFormAlter(array &$form, FormStateInterface $form_state): void {
    $form_object = $form_state->getFormObject();
    // New entities have no menu links yet.
    if (!$form_object instanceof ContentEntityForm || $form_object->getOperation() !== 'edit') {
      return;
    }
    $entity = $form_object->getEntity();
    if (!in_array($entity->getEntityTypeId(), $this->tracker->getTrackedEntityTypes())) {
      return;
    }

    // This replaces the table of the Menu Entity Index module.
    $links = $this->getMenuLinkRows($entity);
    $form['menu_entity_index'] = [
      '#type' => 'details',
      '#title' => $this->formatPlural(count($links), 'Referenced by 1 menu link', 'Referenced by @count menu links'),
      '#open' => FALSE,
      '#access' => $this->currentUser->hasPermission('view menu_entity_index form field'),
      'table' => [
        '#type' => 'table',
        '#header' => [
          $this->t('Menu'),
          $this->t('Label'),
          $this->t('Level'),
          $this->t('Primary'),
        ],
        '#empty' => $this->t('- None -'),
      ] + $links,
    ];

    $tokens = $entity instanceof NodeInterface ? $this->getTokenRows($entity) : [];
    if ($tokens) {
      $form['cascades_for_node'] = [
        '#type' => 'details',
        '#title' => $this->formatPlural(count($tokens), 'May get values from 1 token set', 'May get values from @count tokens'),
        '#open' => FALSE,
        '#access' => $this->currentUser->hasPermission('administer nodes'),
        'table' => [
          '#type' => 'table',
          '#header' => [$this->t('Base'), $this->t('Type'), $this->t('Result')],
          '#empty' => $this->t('- None -'),
        ] + $tokens,
      ];
      if ($this->moduleHandler->moduleExists('help')) {
        $form['cascades_for_node']['#description'] = $this->t('Please refer to the <a href=":help" target="_blank">help page</a> for more details on token use.', [
          ':help' => Url::fromRoute('help.page', ['name' => 'yse_cascades'])->toString(),
        ]);
      }
    }
  }

  /**
   * Gets a table row for each menu link to an entity.
   */
  protected function getMenuLinkRows(EntityInterface $entity): array {
    $result = $this->connection->select('menu_entity_index', 'i')
      ->fields('i', ['entity_id', 'menu_name', 'level', 'langcode'])
      ->condition('target_type', $entity->getEntityTypeId())
      ->condition('target_id', $entity->id())
      ->condition('entity_type', 'menu_link_content')
      ->orderBy('menu_name')
      ->orderBy('level')
      ->execute();
    $rows = [];
    foreach ($result as $row) {
      $link = $this->entityTypeManager->getStorage('menu_link_content')->load($row->entity_id);
      if (!$link instanceof MenuLinkContentInterface) {
        continue;
      }
      if ($link instanceof TranslatableInterface && $link->hasTranslation($row->langcode)) {
        $link = $link->getTranslation($row->langcode);
      }
      $menu = $this->entityTypeManager->getStorage('menu')->load($row->menu_name);
      $rows[] = [
        'menu' => ['#plain_text' => $menu?->label() ?? $row->menu_name],
        'label' => $link->access('view') ? [
          '#type' => 'link',
          '#title' => $link->getTitle(),
          '#url' => $link->toUrl(),
        ] : ['#plain_text' => $link->getTitle()],
        'level' => ['#plain_text' => $row->level],
        'primary' => ['#plain_text' => $link->get('primary')->value ?? ''],
      ];
    }
    return $rows;
  }

  /**
   * Gets a table row for each field that gives a node values through tokens.
   */
  protected function getTokenRows(NodeInterface $node): array {
    $defaults = $this->nodeFormUtils->getMenuLinkDefaults($node);
    if (empty($defaults['id'])) {
      return [];
    }
    $rows = [];
    foreach ($this->treeUtils->harvestMenuLinkContentExtras($defaults['id']) as $field_name => $result) {
      $technique = $result['technique'];
      if (!in_array($technique, ['catalog', 'collect', 'levelup', 'feature'], TRUE) || empty($result['source_nodes'])) {
        continue;
      }
      $values = [];
      foreach ($result['value_string'] as $key => $value) {
        $nid = $result['source_nodes'][$key] ?? NULL;
        $values[] = ($nid ? [
          '#type' => 'link',
          '#title' => $value,
          '#url' => Url::fromRoute('entity.node.canonical', ['node' => $nid]),
          '#attributes' => ['target' => '_xtra', 'class' => ['xtramarkup']],
        ] : ['#plain_text' => $value]) + ['#prefix' => $values ? ', ' : ''];
      }
      $token = 'cascades:' . str_replace('field_', 'token_', $field_name);
      $rows[] = [
        'base' => ['#plain_text' => $technique === 'levelup' ? $token . ':levelup' : $token],
        'type' => ['#plain_text' => $technique],
        'result' => $values,
      ];
    }
    return $rows;
  }

}
