<?php

namespace Drupal\Tests\media_thumbnails_jp2\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\media\MediaTypeInterface;
use Drupal\media_thumbnails_jp2\Plugin\MediaThumbnail\MediaThumbnailJp2;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the JPEG 2000 thumbnail plugin definition, requirements and uninstall.
 *
 * @group media_thumbnails_jp2
 */
#[RunTestsInSeparateProcesses]
class MediaThumbnailJp2PluginTest extends KernelTestBase {

  use MediaTypeCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'media_thumbnails_jp2',
    'media_thumbnails',
    'media',
    'file',
    'image',
    'field',
    'user',
    'system',
    'dblog',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('user', ['users_data']);
    $this->installSchema('dblog', ['watchdog']);
    $this->installConfig([
      'field',
      'system',
      'image',
      'file',
      'media',
      'media_thumbnails',
    ]);
  }

  /**
   * Tests that the plugin is discovered with its label and MIME type.
   */
  public function testPluginDefinition() {
    $manager = $this->container->get('plugin.manager.media_thumbnail');
    $definition = $manager->getDefinition('media_thumbnail_jp2');
    $this->assertSame(MediaThumbnailJp2::class, $definition['class']);
    $this->assertSame('media_thumbnails_jp2', $definition['provider']);
    $this->assertSame('Media Thumbnail Jp2', (string) $definition['label']);
    $this->assertSame(['image/jp2'], $definition['mime']);
  }

  /**
   * Tests that the plugin handles JPEG 2000 media and nothing else.
   */
  public function testPluginSelectedByMimeType() {
    $type = $this->createMediaType('file');
    $manager = $this->container->get('plugin.manager.media_thumbnail');

    $jp2 = $this->createMedia($type, 'scan.jp2', 'image/jp2');
    $this->assertSame('media_thumbnail_jp2', $manager->getPluginId($jp2));
    $this->assertTrue($manager->hasPlugin($jp2));

    $others = [
      'scan.tif' => 'image/tiff',
      'photo.jpg' => 'image/jpeg',
      'report.pdf' => 'application/pdf',
    ];
    foreach ($others as $filename => $mime) {
      $media = $this->createMedia($type, $filename, $mime);
      $this->assertNull($manager->getPluginId($media), $mime);
      $this->assertFalse($manager->hasPlugin($media), $mime);
    }

    // A media item without a file has no plugin.
    $empty = Media::create(['bundle' => $type->id(), 'name' => 'Empty']);
    $this->assertNull($manager->getPluginId($empty));
  }

  /**
   * Tests the plugin without the Imagick extension: no thumbnail, a warning.
   */
  public function testWithoutImagick() {
    if (extension_loaded('imagick')) {
      $this->markTestSkipped('The Imagick extension is loaded.');
    }
    file_put_contents('public://scan.jp2', 'not an image');
    $plugin = $this->container->get('plugin.manager.media_thumbnail')
      ->createInstance('media_thumbnail_jp2', ['width' => 500]);

    $this->assertNull($plugin->createThumbnail('public://scan.jp2'));
    $messages = $this->container->get('database')->select('watchdog', 'w')
      ->fields('w', ['message'])
      ->condition('type', 'media thumbnails')
      ->execute()
      ->fetchCol();
    $this->assertContains('Imagick php extension not loaded.', $messages);
  }

  /**
   * Tests hook_requirements(): an error without Imagick, OK with it.
   */
  public function testRequirements() {
    require_once $this->root . '/core/includes/install.inc';
    $this->container->get('module_handler')
      ->loadInclude('media_thumbnails_jp2', 'install');

    foreach (['install', 'runtime'] as $phase) {
      $requirements = media_thumbnails_jp2_requirements($phase);
      $this->assertSame(['imagick'], array_keys($requirements));
      $requirement = $requirements['imagick'];
      $this->assertSame('ImageMagick', (string) $requirement['title']);
      if (extension_loaded('imagick')) {
        $this->assertSame('Enabled', (string) $requirement['value']);
        $this->assertArrayNotHasKey('severity', $requirement);
      }
      else {
        $this->assertSame('Not found', (string) $requirement['value']);
        $this->assertSame(REQUIREMENT_ERROR, $requirement['severity']);
        $this->assertStringContainsString('ImageMagick PHP extension', (string) $requirement['description']);
      }
    }
  }

  /**
   * Tests that uninstalling removes the plugin and reinstalling restores it.
   */
  public function testUninstallAndReinstall() {
    $installer = $this->container->get('module_installer');

    $installer->uninstall(['media_thumbnails_jp2']);
    $this->assertFalse($this->container->get('module_handler')->moduleExists('media_thumbnails_jp2'));
    $this->assertFalse($this->container->get('plugin.manager.media_thumbnail')->hasDefinition('media_thumbnail_jp2'));
    $this->assertTrue($this->container->get('module_handler')->moduleExists('media_thumbnails'));

    $installer->install(['media_thumbnails_jp2']);
    $this->assertTrue($this->container->get('plugin.manager.media_thumbnail')->hasDefinition('media_thumbnail_jp2'));
  }

  /**
   * Creates an unsaved media item whose source is a new file entity.
   *
   * @param \Drupal\media\MediaTypeInterface $type
   *   The media type.
   * @param string $filename
   *   The file name.
   * @param string $mime
   *   The file's MIME type.
   *
   * @return \Drupal\media\MediaInterface
   *   The media item.
   */
  protected function createMedia(MediaTypeInterface $type, string $filename, string $mime): MediaInterface {
    $file = File::create([
      'uri' => 'public://' . $filename,
      'filename' => $filename,
      'filemime' => $mime,
    ]);
    $file->save();
    $source_field = $type->getSource()->getConfiguration()['source_field'];
    return Media::create([
      'bundle' => $type->id(),
      'name' => $filename,
      $source_field => $file->id(),
    ]);
  }

}
