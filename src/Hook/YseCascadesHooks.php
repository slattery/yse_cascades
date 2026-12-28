<?php

declare(strict_types=1);

namespace Drupal\yse_cascades\Hook;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\Order;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\yse_cascades\Service\NodeFormUtils;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hook implementations for yse_cascades.
 */
class YseCascadesHooks {

  use StringTranslationTrait;

  public function __construct(
    #[Autowire(service: 'yse_cascades.nodeform_utils')]
    protected NodeFormUtils $nodeFormUtils,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): ?string {
    if ($route_name !== 'help.page.yse_cascades') {
      return NULL;
    }
    $fields = Url::fromRoute('help.help_topic', ['id' => 'yse_cascades.fields']);
    $tokens = Url::fromRoute('help.help_topic', ['id' => 'yse_cascades.tokens']);
    return '<h2>' . $this->t('About') . '</h2>'
      . '<p>' . $this->t('The YSE Cascades module lets pages take values from the menu links above them, through tokens. See <a href=":fields">Adding cascading fields to a menu</a> and <a href=":tokens">Using cascading values in tokens and URL aliases</a> for details.', [
        ':fields' => $fields->toString(),
        ':tokens' => $tokens->toString(),
      ]) . '</p>';
  }

  /**
   * Implements hook_form_BASE_FORM_ID_alter() for \Drupal\node\Form\NodeForm.
   *
   * This replaces the menu settings of the Menu UI module, so it runs last.
   */
  #[Hook('form_node_form_alter', order: Order::Last)]
  public function formNodeFormAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    $this->nodeFormUtils->formNodeFormAlter($form, $form_state, $form_id);
  }

}
