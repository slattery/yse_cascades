<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_cascades\Kernel;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the help page and the help topics.
 */
#[Group('yse_cascades')]
#[RunTestsInSeparateProcesses]
class HelpTest extends CascadesKernelTestBase {

  /**
   * Tests that the help page links to the topics, and that they show.
   */
  public function testHelp(): void {
    \Drupal::service('module_installer')->install(['help']);
    $this->drupalGet('admin/help/yse_cascades');
    $this->assertSame(200, $this->getSession()->getStatusCode());
    $titles = [
      'fields' => 'Adding cascading fields to a menu',
      'tokens' => 'Using cascading values in tokens and URL aliases',
    ];
    foreach ($titles as $topic => $title) {
      $path = "/admin/help/topic/yse_cascades.$topic";
      $this->assertSame($path, $this->getSession()->getPage()->findLink($title)?->getAttribute('href'));
    }
    foreach (['fields' => 'field_catalog_', 'tokens' => '[node:cascades:stepself]'] as $topic => $text) {
      $this->drupalGet("admin/help/topic/yse_cascades.$topic");
      $this->assertSame(200, $this->getSession()->getStatusCode());
      $this->assertStringContainsString($text, $this->getSession()->getPage()->getText());
    }
  }

}
