<?php

namespace Drupal\yse_cascades\Service;

use Drupal\Core\DependencyInjection\DependencySerializationTrait;
use Drupal\Core\Entity\Display\EntityFormDisplayInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Menu\MenuParentFormSelectorInterface;
use Drupal\Core\Render\Element;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Drupal\menu_item_extras\Entity\MenuItemExtrasMenuLinkContent;
use Drupal\menu_item_extras\Utility\Utility as ExtraUtils;
use Drupal\menu_link_content\MenuLinkContentInterface;
use Drupal\node\NodeInterface;
use Drupal\node\NodeTypeInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Adds the fields of menu links to the node form.
 *
 * The fields come from the "nodeform" form display of the menu.
 */
class NodeFormUtils {

  use DependencySerializationTrait;
  use StringTranslationTrait;

  public function __construct(
    protected MenuParentFormSelectorInterface $menuParentFormSelector,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected EntityFieldManagerInterface $entityFieldManager,
    protected PrivateTempStoreFactory $privateTempStoreFactory,
    protected EntityRepositoryInterface $entityRepository,
    protected RequestStack $requestStack,
    protected AccountInterface $currentUser,
  ) {}

  /**
   * Replaces the fields when another parent link is chosen.
   *
   * @param array $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array
   *   The container with the fields of the chosen menu. It is empty if the menu
   *   has none.
   */
  public function editMenuExtraRefresh(array &$form, FormStateInterface $form_state): array {
    $extra = &$form['menu']['link']['extra'];
    foreach (Element::children($extra) as $key) {
      unset($extra[$key]);
    }
    $values = $form_state->getValue('menu') ?? $form_state->getUserInput()['menu'] ?? [];
    if (empty($values['menu_parent'])) {
      return $extra;
    }

    $menu_name = explode(':', $values['menu_parent'])[0];
    $display = $this->getFormDisplay($menu_name);
    if ($display && $this->hasExtras($menu_name)) {
      $link = $this->createMenuLink($menu_name);
      // Someone can choose several parents before saving. Use the current
      // values if the last one was in the same menu, or else those from the
      // last time that this menu was chosen.
      $prior = $this->getTempState($form, $form_state);
      if (!empty($prior[$menu_name])) {
        $source = $prior['last_menu_chosen'] == $menu_name ? $values : $prior[$menu_name];
        foreach ($link->getFieldDefinitions() as $field_name => $definition) {
          if ($definition instanceof BaseFieldDefinition || str_starts_with($field_name, 'field_')) {
            $form_state->setValue($field_name, $source['extra'][$field_name][0]['value']
              ?? $source['extra'][$field_name]['value']
              ?? $source[$field_name][0]['value']
              ?? $source[$field_name]['value']
              ?? NULL);
          }
        }
      }
      $this->buildExtras($display, $link, $extra, $form_state);
      foreach (Element::children($extra) as $key) {
        $this->processWidget($extra[$key], $form_state, $key);
      }
    }
    $this->saveTempState($form, $form_state, $menu_name, $values);
    return $extra;
  }

  /**
   * Replaces the menu settings of the Menu UI module on the node form.
   *
   * They are the same, but use the primary link and have extra fields.
   *
   * @param array $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param string $form_id
   *   The ID of the form.
   *
   * @see \Drupal\menu_ui\Hook\MenuUiHooks::formNodeFormAlter()
   */
  public function formNodeFormAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    $is_ajax = (bool) $this->requestStack->getCurrentRequest()?->isXmlHttpRequest();
    if ($is_ajax && !$form_state->getTriggeringElement()) {
      // The form is built again once it is known what was changed.
      return;
    }

    $node = $this->getNode($form_state);
    $defaults = $node ? $this->getMenuLinkDefaults($node) : NULL;
    if (!$node || !$defaults) {
      return;
    }
    $available_menus = [];
    foreach ($this->entityTypeManager->getStorage('menu')->loadMultiple($this->getMenuNames($node)) as $menu) {
      $available_menus[$menu->id()] = $menu->label();
    }
    $parent = $defaults['id'] ? $defaults['menu_name'] . ':' . $defaults['parent'] : $this->getDefaultParent($node);
    $parent_element = $this->menuParentFormSelector->parentSelectElement($parent, $defaults['id'], $available_menus);
    // If no possible parent menu items were found, there is nothing to display.
    if (empty($parent_element)) {
      return;
    }

    $form['menu'] = [
      '#type' => 'details',
      '#title' => $this->t('Menu settings'),
      '#access' => $this->currentUser->hasPermission('administer menu'),
      '#open' => (bool) $defaults['id'],
      '#group' => 'advanced',
      '#attached' => [
        'library' => ['menu_ui/drupal.menu_ui'],
      ],
      '#tree' => TRUE,
      '#weight' => -2,
      '#attributes' => ['class' => ['menu-link-form']],
      '#element_validate' => [[static::class, 'setDefaultTitle']],
    ];
    $form['menu']['enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Provide a menu link'),
      '#default_value' => (int) (bool) $defaults['id'],
    ];
    $form['menu']['link'] = [
      '#type' => 'container',
      '#parents' => ['menu'],
      '#states' => [
        'invisible' => [
          'input[name="menu[enabled]"]' => ['checked' => FALSE],
        ],
      ],
    ];
    $element = &$form['menu']['link'];
    foreach (['id', 'entity_id'] as $key) {
      $element[$key] = ['#type' => 'value', '#value' => $defaults[$key]];
    }
    $element['title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Menu link title'),
      '#default_value' => $defaults['title'],
      '#maxlength' => $defaults['title_max_length'],
    ];
    $element['description'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Description'),
      '#default_value' => $defaults['description'],
      '#description' => $this->t('Shown when hovering over the menu link.'),
      '#maxlength' => $defaults['description_max_length'],
    ];
    $element['menu_parent'] = $parent_element;
    $element['menu_parent']['#title'] = $this->t('Parent link');
    $element['menu_parent']['#attributes']['class'][] = 'menu-parent-select';
    $element['menu_parent']['#ajax'] = [
      'callback' => [$this, 'editMenuExtraRefresh'],
      'event' => 'change',
      'wrapper' => 'edit-menu-extra',
      'method' => 'replace',
    ];
    $element['weight'] = [
      '#type' => 'number',
      '#title' => $this->t('Weight'),
      '#default_value' => $defaults['weight'],
      '#description' => $this->t('Menu links with lower weights are displayed before links with higher weights.'),
    ];
    $element['extra'] = [
      '#attributes' => ['id' => 'edit-menu-extra'],
      '#type' => 'container',
      '#parents' => ['menu', 'extra'],
      '#tree' => TRUE,
    ];
    $element['tempstore_key'] = [
      '#attributes' => ['id' => 'tempstore_key'],
      '#type' => 'hidden',
      '#value' => $this->makeTempStoreKey($node, $form_state, $form_id),
    ];

    $link = $this->getMenuLink($defaults);
    $has_extras = $this->hasExtras($link->getMenuName());
    foreach ($link->getFieldDefinitions() as $field_name => $definition) {
      if ($definition instanceof BaseFieldDefinition || ($has_extras && str_starts_with($field_name, 'field_'))) {
        $form_state->setValue($field_name, $link->get($field_name)->value);
      }
    }
    if ($display = $this->getFormDisplay($link->getMenuName())) {
      $this->buildExtras($display, $link, $element['extra'], $form_state);
    }
    // Always add this: another menu, with fields, can be chosen later.
    foreach (Element::children($form['actions']) as $action) {
      if ($action !== 'preview' && ($form['actions'][$action]['#type'] ?? '') === 'submit') {
        $form['actions'][$action]['#submit'][] = [$this, 'saveMenuLinkFields'];
      }
    }
    if (!$is_ajax) {
      // Keep the stored values, in case someone chooses another menu and then
      // comes back to this one.
      $this->saveTempState($form, $form_state, $link->getMenuName(), $link->toArray());
    }
  }

  /**
   * Element validation: gives a menu link without a title that of the page.
   *
   * Core does this too, but only after Menu Item Extras has saved the link. It
   * then has the wrong type, and loses its extra fields.
   */
  public static function setDefaultTitle(array &$element, FormStateInterface $form_state): void {
    $menu = $form_state->getValue('menu');
    if (!empty($menu['enabled']) && trim($menu['title'] ?? '', " \n\r\t\v\0") === '') {
      $form_state->setValue(['menu', 'title'], $form_state->getValue(['title', 0, 'value']) ?? '');
    }
  }

  /**
   * Submit handler: saves the extra fields.
   *
   * It runs after the handlers that save the node and its menu link.
   *
   * @param array $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function saveMenuLinkFields(array $form, FormStateInterface $form_state): void {
    // Do nothing if the link is being removed, or the node is not being saved.
    if (empty($form_state->getValue(['menu', 'enabled']))
      || !$form_state->getTemporaryValue('entity_validated')
      || !in_array('::save', $form_state->getTriggeringElement()['#submit'] ?? [], TRUE)
    ) {
      return;
    }
    $node = $this->getNode($form_state);
    $defaults = $node ? $this->getMenuLinkDefaults($node) : NULL;
    $link = $defaults ? $this->getMenuLink($defaults) : NULL;
    if (!$link || $link->isNew()) {
      return;
    }
    if ($display = $this->getFormDisplay($link->getMenuName())) {
      $display->extractFormValues($link, $form['menu']['link']['extra'], $form_state);
      $link->save();
      $this->getTempStore()->delete($this->getTempStoreName($form, $form_state));
    }
  }

  /**
   * Gets the values of the menu link that represents a node.
   *
   * This is the primary link. If there is none, it is the first link in the
   * default menu of the content type, or else in its other menus.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   *
   * @return array|null
   *   The values for the menu link form, with an empty ID if the node has no
   *   link. NULL if nodes of this type can't be in a menu.
   */
  public function getMenuLinkDefaults(NodeInterface $node): ?array {
    $menus = $this->getMenuNames($node);
    if (!$menus) {
      return NULL;
    }
    $default_menu = strtok($this->getDefaultParent($node), ':') ?: reset($menus);
    $link = $node->id() ? $this->findMenuLink($node, $menus, $default_menu) : NULL;
    $definitions = $link
      ? $link->getFieldDefinitions()
      : $this->entityFieldManager->getFieldDefinitions('menu_link_content', in_array('main', $menus) ? 'main' : reset($menus));

    $defaults = [
      'entity_id' => $link ? $link->id() : 0,
      'id' => $link ? $link->getPluginId() : '',
      'title' => $link ? $link->getTitle() : '',
      'title_max_length' => $definitions['title']->getSetting('max_length'),
      'description' => $link ? $link->getDescription() : '',
      'description_max_length' => $definitions['description']->getSetting('max_length'),
      'menu_name' => $link ? $link->getMenuName() : $default_menu,
      'parent' => $link ? $link->getParentId() : '',
      'weight' => $link ? $link->getWeight() : 0,
    ];
    foreach ($definitions as $field_name => $definition) {
      if (!$definition instanceof BaseFieldDefinition && str_starts_with($field_name, 'field_')) {
        $defaults[$field_name] = $link ? $link->get($field_name)->value : '';
      }
    }
    return $defaults;
  }

  /**
   * Finds the menu link that represents a node.
   */
  protected function findMenuLink(NodeInterface $node, array $menus, string $default_menu): ?MenuLinkContentInterface {
    $storage = $this->entityTypeManager->getStorage('menu_link_content');
    $query = fn(array $in_menus) => $storage->getQuery()
      ->accessCheck()
      ->condition('link.uri', PrimaryLink::getUris($node->id()), 'IN')
      ->condition('menu_name', $in_menus, 'IN')
      ->sort('id')
      ->range(0, 1);

    $ids = $query($menus)->condition('primary', 1)->execute();
    // Without a primary link, do the same as the Menu UI module.
    if (!$ids && in_array($default_menu, $menus)) {
      $ids = $query([$default_menu])->execute();
    }
    $ids = $ids ?: $query($menus)->execute();
    $link = $ids ? $storage->load(reset($ids)) : NULL;
    return $link ? $this->entityRepository->getTranslationFromContext($link) : NULL;
  }

  /**
   * Gets the node that a form is for.
   */
  protected function getNode(FormStateInterface $form_state): ?NodeInterface {
    $form_object = $form_state->getFormObject();
    $node = $form_object instanceof EntityFormInterface ? $form_object->getEntity() : NULL;
    return $node instanceof NodeInterface ? $node : NULL;
  }

  /**
   * Gets the names of the menus in which a node can be placed.
   */
  protected function getMenuNames(NodeInterface $node): array {
    return array_values($this->getMenuSetting($node, 'available_menus', ['main']));
  }

  /**
   * Gets the default parent for new links, such as "main:".
   */
  protected function getDefaultParent(NodeInterface $node): string {
    return $this->getMenuSetting($node, 'parent', 'main:');
  }

  /**
   * Gets a setting that the Menu UI module stores with the content type.
   */
  protected function getMenuSetting(NodeInterface $node, string $name, mixed $default): mixed {
    $type = $this->entityTypeManager->getStorage('node_type')->load($node->bundle());
    return $type instanceof NodeTypeInterface ? $type->getThirdPartySetting('menu_ui', $name, $default) : $default;
  }

  /**
   * Tells whether a menu has extra fields.
   */
  protected function hasExtras(string $menu_name): bool {
    return ExtraUtils::checkBundleHasExtraFieldsThanEntity('menu_link_content', $menu_name);
  }

  /**
   * Loads the form display with the fields for the node form.
   */
  protected function getFormDisplay(string $menu_name): ?EntityFormDisplayInterface {
    return $this->entityTypeManager->getStorage('entity_form_display')->load("menu_link_content.$menu_name.nodeform");
  }

  /**
   * Loads the menu link for a set of values, or creates it without saving.
   */
  protected function getMenuLink(array $defaults): MenuLinkContentInterface {
    $link = $defaults['entity_id'] ? $this->entityTypeManager->getStorage('menu_link_content')->load($defaults['entity_id']) : NULL;
    return $link ?? MenuItemExtrasMenuLinkContent::create($defaults);
  }

  /**
   * Creates an empty menu link in a menu, without saving it.
   */
  protected function createMenuLink(string $menu_name): MenuLinkContentInterface {
    return MenuItemExtrasMenuLinkContent::create(['menu_name' => $menu_name]);
  }

  /**
   * Adds the extra fields and the view mode to their container.
   */
  protected function buildExtras(EntityFormDisplayInterface $display, MenuLinkContentInterface $link, array &$extra, FormStateInterface $form_state): void {
    $display->buildForm($link, $extra, $form_state);
    // The other fields are already on the form.
    foreach (Element::children($extra) as $key) {
      if (!str_starts_with($key, 'field_') && !str_starts_with($key, 'view_mode')) {
        unset($extra[$key]);
      }
    }
  }

  /**
   * Does what the form builder would do for a field that is added with AJAX.
   *
   * This supports widgets for one value, with an element named "value".
   */
  protected function processWidget(array &$element, FormStateInterface $form_state, string $key): void {
    $dashed = str_replace('_', '-', $key);
    if (!empty($element['widget']['value'])) {
      $widget = &$element['widget'];
      $id = "edit-menu-extra-$dashed-value";
      $name = "menu[extra][$key][value]";
    }
    elseif (!empty($element['widget'][0]['value'])) {
      $widget = &$element['widget'][0];
      $id = "edit-menu-extra-$dashed-0-value";
      $name = "menu[extra][$key][0][value]";
    }
    else {
      return;
    }
    $element['widget'] += ['#attributes' => []];
    $widget['#attributes']['data-drupal-selector'] = "edit-menu-extra-$dashed";
    $widget['#id'] = "edit-menu-extra-$dashed";
    $widget['#field_name'] ??= $key;

    $input = &$widget['value'];
    $input['#id'] = $id;
    $input['#name'] = $id;
    $input['#attributes']['id'] = $id;
    $input['#attributes']['data-drupal-selector'] = $id;
    $input['#attributes']['name'] = $name;
    $input['#description'] = $widget['#description'] ?? NULL;
    $input['#description_display'] = 'after';

    $value = $form_state->getValue($key);
    switch ($input['#type']) {
      case 'checkbox':
        $input['#checked'] = $input['#default_value'] = $input['#value'] = $value ?? FALSE;
        break;

      case 'select':
        $input['#default_value'] = $input['#value'] = $value && isset($input['#options'][$value]) ? $value : NULL;
        break;

      case 'textfield':
        $input['#default_value'] = $input['#value'] = $value;
        break;
    }
  }

  /**
   * Gets the store with the values of forms that have not been saved yet.
   */
  protected function getTempStore() {
    return $this->privateTempStoreFactory->get('yse_menu_item_extras');
  }

  /**
   * Gets the name under which the values of a form are stored.
   */
  protected function getTempStoreName(array $form, FormStateInterface $form_state): string {
    $key = $form_state->getUserInput()['menu']['tempstore_key'] ?? $form['menu']['link']['tempstore_key']['#value'] ?? '';
    return 'previous_extra_menudata_' . $key;
  }

  /**
   * Gets the values from the parents that were chosen before, for each menu.
   */
  protected function getTempState(array $form, FormStateInterface $form_state): array {
    return $this->getTempStore()->get($this->getTempStoreName($form, $form_state)) ?? [];
  }

  /**
   * Stores the values for one menu.
   */
  protected function saveTempState(array $form, FormStateInterface $form_state, string $menu_name, array $values): void {
    $state = $this->getTempState($form, $form_state);
    $state['last_menu_chosen'] = $menu_name;
    $state[$menu_name] = $values;
    $this->getTempStore()->set($this->getTempStoreName($form, $form_state), $state);
  }

  /**
   * Makes a key that tells the forms of one user apart.
   */
  protected function makeTempStoreKey(NodeInterface $node, FormStateInterface $form_state, string $form_id): string {
    // New nodes have no ID, so use the time at which the form was opened.
    return $form_state->getUserInput()['menu']['tempstore_key']
      ?? $form_id . '-' . (str_ends_with($form_id, 'edit_form') ? $node->id() : $node->getCreatedTime());
  }

}
