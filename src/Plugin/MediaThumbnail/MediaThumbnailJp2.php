<?php

namespace Drupal\media_thumbnails_jp2\Plugin\MediaThumbnail;

use Drupal\media_thumbnails\Plugin\MediaThumbnailBase;

/**
 * Media thumbnail plugin for jp2 documents.
 *
 * @MediaThumbnail(
 *   id = "media_thumbnail_jp2",
 *   label = @Translation("Media Thumbnail Jp2"),
 *   mime = {
 *     "image/jp2",
 *   }
 * )
 */
class MediaThumbnailJp2 extends MediaThumbnailBase {

  /**
   * Creates a managed thumbnail file using the passed source file uri.
   *
   * {@inheritdoc}
   */
  public function createThumbnail($sourceUri) {

    // Check the required php extension.
    if (!extension_loaded('imagick')) {
      $this->logger->warning($this->t('Imagick php extension not loaded.'));
      return NULL;
    }

    // Imagick doesn't support stream wrappers!
    $path = $this->fileSystem->realpath($sourceUri);

    $width = $this->configuration['width'] ?? 500;

    // Convert the Jp2 to a JPEG in a new temporary file, so that files with
    // the same name never share it, and remove it afterwards.
    $image = NULL;
    $temporary = $this->fileSystem->tempnam('temporary://', 'media_thumbnails_jp2_');
    $output_path = $temporary ? $this->fileSystem->realpath($temporary) : FALSE;
    if ($path && $output_path) {
      // File names can contain spaces and shell characters.
      $cmd = "convert " . escapeshellarg($path) . " -resize " . escapeshellarg($width . "x" . $width) . " " . escapeshellarg("jpg:" . $output_path) . " 2>&1";
      exec($cmd, $output, $status);
      if ($status === 0 && filesize($output_path)) {
        $im = new \Imagick();
        try {
          $im->readimage($output_path);
          $image = $im->getImageBlob();
        }
        catch (\ImagickException $e) {
          $this->logger->warning($e->getMessage());
        }
        $im->clear();
        $im->destroy();
      }
      else {
        $this->logger->warning('Could not convert @path: @output', [
          '@path' => $path,
          '@output' => implode(' ', $output),
        ]);
      }
    }
    if ($temporary) {
      $this->fileSystem->unlink($temporary);
    }

    if ($image !== NULL) {
      // Return a new managed file object using the generated thumbnail.
      return \Drupal::service('file.repository')->writeData($image, $sourceUri . ".jpg");
    }

    $im = new \Imagick();
    $sourceUri = \Drupal::config('media.settings')->get('icon_base_uri') . '/generic.png';
    $path = $this->fileSystem->realpath($sourceUri);
    // The icon is missing e.g. on a site whose public files weren't all
    // copied over.
    try {
      $im->readimage($path);
      $image = $im->getImageBlob();
    }
    catch (\ImagickException $e) {
      $this->logger->warning($e->getMessage());
      return NULL;
    }
    finally {
      $im->clear();
      $im->destroy();
    }
    // Return generic thumbnail.
    return \Drupal::service('file.repository')->writeData($image, $sourceUri);
  }

}
