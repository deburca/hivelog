<?php

declare(strict_types=1);

namespace Drupal\Tests\hivelog\Kernel;

use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Field\FieldPurger;
use Drupal\hivelog\Entity\HiveInspection;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that update 10044 repairs what update 10043 leaves behind (task 0308).
 */
#[Group('hivelog')]
#[RunTestsInSeparateProcesses]
class DiseaseSignsSchemaUpdateTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'datetime',
    'options',
    'file',
    'image',
    'geofield',
    'hivelog',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'file', 'apiary', 'hive', 'queen', 'hive_inspection'] as $type) {
      $this->installEntitySchema($type);
    }
    \Drupal::moduleHandler()->loadInclude('hivelog', 'install');
  }

  /**
   * Upgrading from a single disease sign, with the purge still queued.
   */
  public function testUpgradeFromSingleValue(): void {
    $this->makeSingleValued();

    hivelog_update_10043();
    $this->runUpdate10044();
    // What cron would do later must not undo the repair.
    $this->purge();

    $this->assertRepaired();
  }

  /**
   * A site where cron has already purged the old field.
   */
  public function testRepairAfterPurge(): void {
    $this->makeSingleValued();
    hivelog_update_10043();
    $this->purge();
    $this->assertArrayHasKey('hive_inspection', \Drupal::entityDefinitionUpdateManager()->getChangeSummary());

    $this->runUpdate10044();

    $this->assertRepaired();
  }

  /**
   * Puts back the single-valued field of before 10043, holding one value.
   */
  protected function makeSingleValued(): void {
    $inspection = \Drupal::entityTypeManager()->getStorage('hive_inspection')->create([]);
    $inspection->save();

    $manager = \Drupal::entityDefinitionUpdateManager();
    $manager->uninstallFieldStorageDefinition($manager->getFieldStorageDefinition('disease_signs', 'hive_inspection'));
    $old = BaseFieldDefinition::create('list_string')
      ->setLabel('Disease Signs')
      ->setSetting('allowed_values', ['nosema' => 'Nosema']);
    $manager->installFieldStorageDefinition('disease_signs', 'hive_inspection', 'hivelog', $old);
    // The entity API follows the code's multi-value field, so write the column.
    $table = \Drupal::entityTypeManager()->getDefinition('hive_inspection')->getBaseTable();
    \Drupal::database()->update($table)
      ->fields(['disease_signs' => 'nosema'])
      ->condition('id', $inspection->id())
      ->execute();
  }

  /**
   * Runs update 10044 until it reports that it has finished.
   */
  protected function runUpdate10044(): void {
    $sandbox = [];
    for ($pass = 0; $pass < 10 && ($sandbox['#finished'] ?? 0) < 1; $pass++) {
      hivelog_update_10044($sandbox);
    }
    $this->assertEquals(1, $sandbox['#finished']);
  }

  /**
   * Purges deleted fields, as cron does.
   */
  protected function purge(): void {
    for ($pass = 0; $pass < 5; $pass++) {
      \Drupal::service(FieldPurger::class)->purgeBatch(100);
    }
  }

  /**
   * No pending definition changes, and the value survived.
   */
  protected function assertRepaired(): void {
    $this->assertArrayNotHasKey('hive_inspection', \Drupal::entityDefinitionUpdateManager()->getChangeSummary());
    $storage = \Drupal::entityTypeManager()->getStorage('hive_inspection');
    $storage->resetCache();
    $inspections = $storage->loadMultiple();
    $inspection = reset($inspections);
    $this->assertInstanceOf(HiveInspection::class, $inspection);
    $this->assertSame('nosema', $inspection->get('disease_signs')->value);
  }

}
