<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_cascades\Kernel;

use Drupal\Core\Form\FormState;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests choosing another parent link on the node form.
 */
#[Group('yse_cascades')]
#[RunTestsInSeparateProcesses]
class NodeFormRefreshTest extends NodeFormTestBase {

  /**
   * Tests that choosing another menu replaces the fields in the form.
   */
  public function testRefresh(): void {
    $this->createLink($this->createPage('Page'), ['field_path_shortcode' => 'short']);
    $trigger = ['_triggering_element_name' => 'menu[menu_parent]', '_drupal_ajax' => 1];
    $query = ['ajax_form' => 1, '_wrapper_format' => 'drupal_ajax'];

    $commands = json_decode($this->sendForm('node/1/edit', ['menu[menu_parent]' => 'other:'], $trigger, $query), TRUE);
    $html = implode('', array_column($commands, 'data'));
    $this->assertStringContainsString('id="edit-menu-extra"', $html);
    $this->assertMatchesRegularExpression('/name="menu\[extra\]\[field_path_shortcode\]\[0\]\[value\]"[^>]* value="short"/', $html);
    // The other menu does not have this field.
    $this->assertStringNotContainsString('field_levelup_homenode', $html);

    $commands = json_decode($this->sendForm('node/1/edit', ['menu[menu_parent]' => 'plain:'], $trigger, $query), TRUE);
    $html = implode('', array_column($commands, 'data'));
    $this->assertStringContainsString('id="edit-menu-extra"', $html);
    $this->assertStringNotContainsString('field_', $html);
  }

  /**
   * Tests a content type that can't be placed in a menu.
   */
  public function testNoMenus(): void {
    $this->allowMenus([]);
    $this->createLink($this->createPage('Page'));
    foreach (['node/1/edit', 'node/add/page'] as $path) {
      $this->drupalGet($path);
      $this->assertSame(200, $this->getSession()->getStatusCode());
      $this->assertNull($this->getSession()->getPage()->findField('menu[enabled]'));
    }
  }

  /**
   * Tests choosing a parent that is not a custom menu link.
   */
  public function testRefreshWithOtherParent(): void {
    $this->createPage('Page');
    $form_state = new FormState();
    $form_state->setUserInput([
      'menu' => [
        'tempstore_key' => 'test',
        'menu_parent' => 'plain:views_view:views.news.page_1',
      ],
    ]);
    $element = ['#name' => 'menu[menu_parent]'];
    $form_state->setTriggeringElement($element);
    $form['menu']['link']['extra'] = ['old' => []];
    $this->assertSame([], \Drupal::service('yse_cascades.nodeform_utils')->editMenuExtraRefresh($form, $form_state));
  }

}
