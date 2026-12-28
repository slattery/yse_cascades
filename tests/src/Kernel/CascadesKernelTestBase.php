<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_cascades\Kernel;

use Behat\Mink\Driver\BrowserKitDriver;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\menu_link_content\MenuLinkContentInterface;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\Tests\HttpKernelUiHelperTrait;
use Drupal\Tests\node\Traits\NodeCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;

/**
 * Installs the module with a content type and a main menu that has extras.
 */
abstract class CascadesKernelTestBase extends KernelTestBase {

  use HttpKernelUiHelperTrait;
  use NodeCreationTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'field', 'text', 'filter', 'node'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installSchema('user', ['users_data']);
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'field', 'filter', 'node']);
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    // Menu Item Extras changes the menu link entity type when it is installed,
    // so use the installer instead of $modules.
    $this->container->get('module_installer')->install(['menu_ui', 'pathauto', 'yse_cascades']);
    $this->container = \Drupal::getContainer();
    $this->setUpCurrentUser(['uid' => 1], [], TRUE);
  }

  /**
   * Adds a field to the links of the main menu, and to their node form.
   */
  protected function addLinkField(string $name, string $type, string $menu = 'main'): void {
    if (!FieldStorageConfig::loadByName('menu_link_content', $name)) {
      FieldStorageConfig::create([
        'entity_type' => 'menu_link_content',
        'field_name' => $name,
        'type' => $type,
      ])->save();
    }
    if (!FieldConfig::loadByName('menu_link_content', $menu, $name)) {
      FieldConfig::create([
        'entity_type' => 'menu_link_content',
        'field_name' => $name,
        'bundle' => $menu,
        'label' => $name,
      ])->save();
    }
    \Drupal::service('entity_display.repository')
      ->getFormDisplay('menu_link_content', $menu, 'nodeform')
      ->setComponent($name, ['type' => $type === 'boolean' ? 'boolean_checkbox' : 'string_textfield'])
      ->save();
  }

  /**
   * Sets the menus in which pages can be placed.
   */
  protected function allowMenus(array $menus): void {
    NodeType::load('page')
      ->setThirdPartySetting('menu_ui', 'available_menus', $menus)
      ->setThirdPartySetting('menu_ui', 'parent', $menus ? reset($menus) . ':' : '')
      ->save();
  }

  /**
   * Creates a page.
   */
  protected function createPage(string $title): NodeInterface {
    return $this->createNode(['type' => 'page', 'title' => $title]);
  }

  /**
   * Creates a menu link to a node.
   */
  protected function createLink(NodeInterface $node, array $values = []): MenuLinkContentInterface {
    $link = \Drupal::entityTypeManager()->getStorage('menu_link_content')->create($values + [
      'title' => $node->label() . ' link',
      'link' => ['uri' => 'entity:node/' . $node->id()],
      'menu_name' => 'main',
      'bundle' => $values['menu_name'] ?? 'main',
    ]);
    $link->save();
    return $link;
  }

  /**
   * Tells whether a link is stored as primary.
   */
  protected function isPrimary(MenuLinkContentInterface $link): bool {
    return (bool) \Drupal::entityTypeManager()->getStorage('menu_link_content')
      ->loadUnchanged($link->id())->get('primary')->value;
  }

  /**
   * Opens a node form, changes values and sends it.
   *
   * The form can't be sent with pressButton(), because its action is the front
   * page in kernel tests.
   *
   * @param string $path
   *   The path of the form.
   * @param array $edit
   *   The values to change, keyed by the name of the form element. NULL clears
   *   a checkbox.
   * @param array $extra
   *   Other values to send instead of pressing "Save".
   * @param array $query
   *   Query parameters for the request.
   *
   * @return string
   *   The content of the response.
   */
  protected function sendForm(string $path, array $edit, array $extra = ['op' => 'Save'], array $query = []): string {
    $this->drupalGet($path);
    $this->assertSame(200, $this->getSession()->getStatusCode());
    $values = [];
    foreach ($this->getSession()->getPage()->findAll('css', 'form.node-form [name]') as $element) {
      $type = $element->getAttribute('type');
      if ($type === 'submit' || ($type === 'checkbox' && !$element->isChecked())) {
        continue;
      }
      $values[$element->getAttribute('name')] = $element->getValue();
    }
    $values = array_filter($edit + $values, fn($value) => $value !== NULL);
    parse_str(http_build_query($values + $extra), $post);
    $driver = $this->getSession()->getDriver();
    $this->assertInstanceOf(BrowserKitDriver::class, $driver);
    $client = $driver->getClient();
    $client->followRedirects(FALSE);
    $server = $query ? ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'] : [];
    $client->request('POST', '/' . $path . ($query ? '?' . http_build_query($query) : ''), $post, [], $server);
    $client->followRedirects(TRUE);
    \Drupal::entityTypeManager()->getStorage('menu_link_content')->resetCache();
    return (string) $client->getInternalResponse()->getContent();
  }

}
