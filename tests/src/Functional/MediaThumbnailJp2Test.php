<?php

namespace Drupal\Tests\media_thumbnails_jp2\Functional;

use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Logger\RfcLogLevel;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\media\MediaTypeInterface;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests thumbnail generation for JPEG 2000 media.
 *
 * The plugin converts the file with ImageMagick's "convert" command and reads
 * the result with the Imagick PHP extension. If the conversion fails, it uses
 * a copy of the generic media icon. Tests that need Imagick, the command and
 * JPEG 2000 support are skipped when they are missing (the CI image has
 * none); the others check that a JPEG 2000 media item can always be saved
 * and shown, whatever its file.
 *
 * @group media_thumbnails_jp2
 */
#[RunTestsInSeparateProcesses]
class MediaThumbnailJp2Test extends BrowserTestBase {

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
    'dblog',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The media type used for JPEG 2000 files.
   *
   * @var \Drupal\media\MediaTypeInterface
   */
  protected MediaTypeInterface $mediaType;

  /**
   * A file a shell command injected through a file name would create.
   *
   * @var string
   */
  protected string $injectedFile;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->mediaType = $this->createMediaType('file', [
      'id' => 'document',
      'label' => 'Document',
    ]);
    $this->injectedFile = getcwd() . '/media_thumbnails_jp2_injected';
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    if (file_exists($this->injectedFile)) {
      unlink($this->injectedFile);
    }
    parent::tearDown();
  }

  /**
   * Tests that a new JPEG 2000 media item gets a JPEG thumbnail of its image.
   */
  public function testThumbnailForJp2Media() {
    $this->requireJp2Support();
    $temporary_files = $this->listTemporaryFiles();
    $file = $this->createJp2File('public://scan.jp2', 1200, 600, 'red');
    $media = $this->createMedia($file);

    $thumbnail = $media->get('thumbnail')->entity;
    $this->assertInstanceOf(FileInterface::class, $thumbnail);
    $this->assertSame('public://scan.jp2.jpg', $thumbnail->getFileUri());
    $this->assertSame('image/jpeg', $thumbnail->getMimeType());
    $this->assertTrue($thumbnail->isPermanent());
    $this->assertImage($thumbnail, 500, 250, 'red');
    // The intermediate JPEG is removed.
    $this->assertSame($temporary_files, $this->listTemporaryFiles());
  }

  /**
   * Tests that the configured width is used.
   */
  public function testConfiguredWidth() {
    $this->requireJp2Support();
    $this->config('media_thumbnails.settings')->set('width', 300)->save();
    $this->createJp2File('public://scan.jp2', 1200, 600, 'red');

    $thumbnail = $this->createThumbnail('public://scan.jp2');
    $this->assertImage($thumbnail, 300, 150, 'red');
  }

  /**
   * Tests a file name with spaces and parentheses.
   */
  public function testFileNameWithSpaces() {
    $this->requireJp2Support();
    $this->createJp2File('public://page 1 (recto).jp2', 800, 400, 'blue');

    $thumbnail = $this->createThumbnail('public://page 1 (recto).jp2');
    $this->assertSame('public://page 1 (recto).jp2.jpg', $thumbnail->getFileUri());
    $this->assertImage($thumbnail, 500, 250, 'blue');
  }

  /**
   * Tests that a file name can't run shell commands.
   */
  public function testFileNameWithShellCommand() {
    $this->requireJp2Support();
    $uri = 'public://scan;touch media_thumbnails_jp2_injected;.jp2';
    $this->createJp2File($uri, 800, 400, 'blue');

    $thumbnail = $this->createThumbnail($uri);
    $this->assertFileDoesNotExist($this->injectedFile);
    $this->assertSame($uri . '.jpg', $thumbnail->getFileUri());
    $this->assertImage($thumbnail, 500, 250, 'blue');
  }

  /**
   * Tests files with the same name in different directories.
   *
   * The thumbnail of a file that can't be converted must not be the image of
   * another file that happens to have the same name.
   */
  public function testSameFileNameInAnotherDirectory() {
    $this->requireJp2Support();
    $this->createJp2File('public://first/page.jp2', 800, 400, 'red');
    $this->writeFile('public://second/page.jp2', 'this is not an image');

    $first = $this->createThumbnail('public://first/page.jp2');
    $this->assertImage($first, 500, 250, 'red');

    $second = $this->createThumbnail('public://second/page.jp2');
    $this->assertGenericThumbnail($second);
    $this->assertFileDoesNotExist('public://second/page.jp2.jpg');
    $this->assertFileDoesNotExist(sys_get_temp_dir() . '/page.jp2.jpg');
  }

  /**
   * Tests a file with JPEG 2000's MIME type but no image data.
   */
  public function testCorruptJp2() {
    $this->writeFile('public://broken.jp2', "\0\0\0\x0CjP  this is not an image");
    $this->assertBrokenFileHandled('public://broken.jp2');
  }

  /**
   * Tests an empty JPEG 2000 file.
   */
  public function testEmptyJp2() {
    $this->writeFile('public://empty.jp2', '');
    $this->assertBrokenFileHandled('public://empty.jp2');
  }

  /**
   * Tests a JPEG 2000 media item whose file is missing on disk.
   */
  public function testMissingJp2() {
    $this->assertBrokenFileHandled('public://missing.jp2');
  }

  /**
   * Tests a broken file when the generic media icon is missing too.
   *
   * This happens on a site whose public files were not all copied over. The
   * plugin can't make a thumbnail at all, so the media item keeps the one the
   * media module gave it.
   */
  public function testBrokenFileWithoutGenericIcon() {
    $this->requireJp2Support();
    $icon = $this->config('media.settings')->get('icon_base_uri') . '/generic.png';
    $this->container->get('file_system')->delete($icon);
    $this->writeFile('public://broken.jp2', 'this is not an image');

    $this->assertNull($this->createThumbnail('public://broken.jp2'));
    $this->assertWarningLogged();

    $media = $this->createMedia($this->saveFile('public://broken.jp2'));
    $this->assertSame('generic.png', $media->get('thumbnail')->entity->getFilename());
  }

  /**
   * Checks that a broken source file gives no error.
   *
   * With Imagick, the thumbnail is a copy of the generic media icon; without
   * it, there is none. A media item with the file saves and its edit form
   * loads.
   *
   * @param string $uri
   *   The URI of the broken file.
   */
  protected function assertBrokenFileHandled(string $uri): void {
    $thumbnail = $this->createThumbnail($uri);
    if (extension_loaded('imagick')) {
      $this->assertGenericThumbnail($thumbnail);
      $this->assertWarningLogged();
    }
    else {
      $this->assertNull($thumbnail);
    }

    $media = $this->createMedia($this->saveFile($uri));
    $this->assertStringStartsWith(
      $this->config('media.settings')->get('icon_base_uri') . '/generic',
      $media->get('thumbnail')->entity->getFileUri()
    );
    $this->assertFileDoesNotExist($uri . '.jpg');

    $this->drupalLogin($this->rootUser);
    $this->drupalGet($media->toUrl('edit-form'));
    $this->assertSession()->statusCodeEquals(200);
  }

  /**
   * Checks that a thumbnail is a copy of the generic media icon.
   *
   * @param \Drupal\file\FileInterface|null $thumbnail
   *   The thumbnail file.
   */
  protected function assertGenericThumbnail(?FileInterface $thumbnail): void {
    $this->assertInstanceOf(FileInterface::class, $thumbnail);
    $icon_base_uri = $this->config('media.settings')->get('icon_base_uri');
    $this->assertStringStartsWith($icon_base_uri . '/generic', $thumbnail->getFileUri());
    $this->assertSame('image/png', $thumbnail->getMimeType());
  }

  /**
   * Checks that the plugin logged a warning.
   */
  protected function assertWarningLogged(): void {
    $count = $this->container->get('database')->select('watchdog', 'w')
      ->condition('type', 'media thumbnails')
      ->condition('severity', RfcLogLevel::WARNING)
      ->countQuery()
      ->execute()
      ->fetchField();
    $this->assertGreaterThan(0, $count);
  }

  /**
   * Checks a thumbnail's format, size and colour.
   *
   * @param \Drupal\file\FileInterface|null $thumbnail
   *   The thumbnail file.
   * @param int $width
   *   The expected width.
   * @param int $height
   *   The expected height.
   * @param string $color
   *   The expected colour of its centre pixel.
   */
  protected function assertImage(?FileInterface $thumbnail, int $width, int $height, string $color): void {
    $this->assertInstanceOf(FileInterface::class, $thumbnail);
    $path = $this->container->get('file_system')->realpath($thumbnail->getFileUri());
    $info = getimagesize($path);
    $this->assertSame([$width, $height, IMAGETYPE_JPEG], [$info[0], $info[1], $info[2]]);
    $image = new \Imagick($path);
    $pixel = $image->getImagePixelColor(intdiv($width, 2), intdiv($height, 2));
    $this->assertTrue($pixel->isPixelSimilar(new \ImagickPixel($color), 0.1), $pixel->getColorAsString());
  }

  /**
   * Skips the test unless JPEG 2000 files can be converted.
   */
  protected function requireJp2Support(): void {
    if (!extension_loaded('imagick')) {
      $this->markTestSkipped('The Imagick extension is not loaded.');
    }
    if (!\Imagick::queryFormats('JP2') || !\Imagick::queryFormats('JPEG')) {
      $this->markTestSkipped('ImageMagick has no JPEG 2000 or JPEG support.');
    }
    exec('command -v convert', $output, $status);
    if ($status !== 0 || !$output) {
      $this->markTestSkipped('The ImageMagick "convert" command is missing.');
    }
  }

  /**
   * Lists the files in the temporary directories.
   *
   * @return string[]
   *   The file paths.
   */
  protected function listTemporaryFiles(): array {
    $temporary = $this->container->get('file_system')->realpath('temporary://');
    return array_merge(glob($temporary . '/*'), glob(sys_get_temp_dir() . '/*.jpg'));
  }

  /**
   * Writes a JPEG 2000 image and creates its file entity.
   *
   * @param string $uri
   *   The file URI.
   * @param int $width
   *   The image width.
   * @param int $height
   *   The image height.
   * @param string $color
   *   The image colour.
   *
   * @return \Drupal\file\FileInterface
   *   The saved file entity.
   */
  protected function createJp2File(string $uri, int $width, int $height, string $color): FileInterface {
    $image = new \Imagick();
    $image->newImage($width, $height, new \ImagickPixel($color));
    $image->setImageFormat('jp2');
    $this->writeFile($uri, $image->getImageBlob());
    return $this->saveFile($uri);
  }

  /**
   * Writes a file, creating its directory.
   *
   * @param string $uri
   *   The file URI.
   * @param string $data
   *   The file contents.
   */
  protected function writeFile(string $uri, string $data): void {
    $directory = dirname($uri);
    $this->container->get('file_system')
      ->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY);
    $this->assertNotFalse(file_put_contents($uri, $data));
  }

  /**
   * Saves a permanent JPEG 2000 file entity.
   *
   * @param string $uri
   *   The file URI.
   *
   * @return \Drupal\file\FileInterface
   *   The saved file entity.
   */
  protected function saveFile(string $uri): FileInterface {
    $file = File::create([
      'uri' => $uri,
      'filename' => basename($uri),
      'filemime' => 'image/jp2',
    ]);
    $file->setPermanent();
    $file->save();
    return $file;
  }

  /**
   * Creates and saves a media item for a file.
   *
   * @param \Drupal\file\FileInterface $file
   *   The source file.
   *
   * @return \Drupal\media\MediaInterface
   *   The saved media item.
   */
  protected function createMedia(FileInterface $file): MediaInterface {
    $media = Media::create([
      'bundle' => $this->mediaType->id(),
      'name' => $file->getFilename(),
      'field_media_file' => $file->id(),
    ]);
    $media->save();
    return $media;
  }

  /**
   * Runs the plugin on a file, as media_thumbnails does.
   *
   * @param string $uri
   *   The source file URI.
   *
   * @return \Drupal\file\FileInterface|null
   *   The thumbnail file, or NULL.
   */
  protected function createThumbnail(string $uri): ?FileInterface {
    $configuration = $this->config('media_thumbnails.settings')->get();
    return $this->container->get('plugin.manager.media_thumbnail')
      ->createInstance('media_thumbnail_jp2', $configuration)
      ->createThumbnail($uri);
  }

}
