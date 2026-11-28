<?php

declare(strict_types=1);

namespace Drupal\Tests\canvas\Kernel\Config;

use Drupal\canvas\Entity\AssetLibrary;
use Drupal\canvas\Entity\CanvasAssetInterface;
use Drupal\Tests\canvas\Kernel\CanvasKernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests Asset Library Storage.
 *
 * @internal
 * @legacy-covers \Drupal\canvas\EntityHandlers\CanvasAssetStorage
 * @legacy-covers \Drupal\canvas\Entity\AssetLibrary
 */
#[RunTestsInSeparateProcesses]
#[Group('canvas')]
class AssetLibraryStorageTest extends CanvasKernelTestBase {

  /**
   * Tests generated files.
   *
   * @legacy-covers \Drupal\canvas\EntityHandlers\CanvasAssetStorage::generateFiles
   */
  public function testGeneratedFiles(): void {
    $asset_library = AssetLibrary::load(AssetLibrary::GLOBAL_ID);
    self::assertNotNull($asset_library);
    $asset_library->delete();

    $asset_library = AssetLibrary::create([
      'id' => 'global',
      'label' => 'Test',
      'js' => [
        'original' => 'console.log("hey");',
        'compiled' => 'console.log("hey");',
      ],
      'css' => [
        'original' => '.test { display: none; }',
        'compiled' => '.test { display: none; }',
      ],
    ]);
    $this->assertGeneratedFiles($asset_library);
  }

  /**
   * Tests that missing files are regenerated when library info is rebuilt.
   *
   * @legacy-covers \Drupal\canvas\Hook\LibraryHooks::libraryInfoBuild
   */
  public function testMissingFilesAreRegeneratedOnLibraryInfoBuild(): void {
    $asset_library = AssetLibrary::load(AssetLibrary::GLOBAL_ID);
    self::assertNotNull($asset_library);
    $asset_library->set('js', [
      'original' => 'console.log("hey");',
      'compiled' => 'console.log("hey");',
    ]);
    $asset_library->set('css', [
      'original' => '.test { display: none; }',
      'compiled' => '.test { display: none; }',
    ]);
    $asset_library->save();
    $css_path = $asset_library->getCssPath();
    $js_path = $asset_library->getJsPath();
    self::assertFileExists($css_path);
    self::assertFileExists($js_path);

    // Simulate the config having been moved to an environment without the
    // generated files.
    unlink($css_path);
    unlink($js_path);
    self::assertFileDoesNotExist($css_path);
    self::assertFileDoesNotExist($js_path);

    // Rebuilding library info (as happens after a cache clear) restores them.
    $this->container->get('library.discovery')->clear();
    $this->container->get('library.discovery')->getLibrariesByExtension('canvas');
    self::assertFileExists($css_path);
    self::assertFileExists($js_path);
    self::assertSame('.test { display: none; }', file_get_contents($css_path));
  }

  protected function assertGeneratedFiles(CanvasAssetInterface $entity): void {
    $this->assertTrue($entity->isNew());

    // Before saving, the corresponding files do not yet exist.
    self::assertFileDoesNotExist($entity->getCssPath());
    self::assertFileDoesNotExist($entity->getJsPath());

    // After saving, they do.
    $entity->save();
    self::assertFileExists($entity->getCssPath());
    self::assertFileExists($entity->getJsPath());

    // After changing without saving, they don't.
    $original_js_path = $entity->getJsPath();
    $entity->set('js', [
      'original' => 'console.log("hallo");',
      'compiled' => 'console.log("hallo");',
    ]);
    self::assertFileDoesNotExist($entity->getJsPath());

    // After saving, it does, and the original also still exists.
    $entity->save();
    self::assertFileExists($entity->getJsPath());
    self::assertFileExists($original_js_path);
  }

}
