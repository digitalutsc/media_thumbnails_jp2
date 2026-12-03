<?php

namespace Drupal\Tests\media_thumbnails_jp2\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the module's status report entry and help page.
 *
 * @group media_thumbnails_jp2
 */
#[RunTestsInSeparateProcesses]
class StatusAndHelpTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['media_thumbnails_jp2', 'help'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests the ImageMagick entry on the status report.
   */
  public function testStatusReport() {
    $this->drupalLogin($this->drupalCreateUser([
      'administer site configuration',
    ]));
    $this->drupalGet('admin/reports/status');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('ImageMagick');
    if (extension_loaded('imagick')) {
      $this->assertSession()->pageTextNotContains('The Media Thumbnails Jp2 module requires the ImageMagick PHP extension.');
    }
    else {
      $this->assertSession()->pageTextContains('Not found');
      $this->assertSession()->pageTextContains('The Media Thumbnails Jp2 module requires the ImageMagick PHP extension.');
      $this->assertSession()->linkByHrefExists('https://www.php.net/manual/en/book.imagick.php');
    }
  }

  /**
   * Tests the help page.
   */
  public function testHelpPage() {
    $this->drupalLogin($this->drupalCreateUser(['access help pages']));
    $this->drupalGet('admin/help/media_thumbnails_jp2');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('The Media Thumbnails jp2 module generates thumbnails for jp2 media entities.');
  }

}
