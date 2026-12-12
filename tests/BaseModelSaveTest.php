<?php

use MedigitalDev\Ci4Base\Models\BaseModel;
use PHPUnit\Framework\TestCase;

final class BaseModelSaveTest extends TestCase
{
    public function testGeneratesUniqueKeyForInsertAndTracksSuccessfulWrite(): void
    {
        $model = new SaveTestModel();

        $result = $model->save(['name' => 'New record']);

        $this->assertTrue($result);
        $this->assertSame([
            ['insert', ['name' => 'New record', 'public_id' => SaveTestModel::GENERATED_ID]],
        ], $model->writes);
        $this->assertSame(SaveTestModel::GENERATED_ID, $model->getInsertedUniqueId());
        $this->assertSame(1, $model->cacheClears);
        $this->assertSame(1, $model->uniqueKeyChecks);
    }

    public function testPreservesExistingUniqueKeyWhenUpdatingObjectWithBlankKey(): void
    {
        $model = new SaveTestModel();
        $model->existingRecords[7] = ['id' => 7, 'public_id' => 'existing-id'];
        $row = (object) ['id' => 7, 'public_id' => null, 'name' => 'Updated'];

        $result = $model->save($row);

        $this->assertTrue($result);
        $this->assertSame('update', $model->writes[0][0]);
        $this->assertSame(7, $model->writes[0][1]);
        $this->assertSame($row, $model->writes[0][2]);
        $this->assertSame('existing-id', $row->public_id);
        $this->assertSame('Updated', $row->name);
        $this->assertNull($model->getInsertedUniqueId());
        $this->assertSame(1, $model->cacheClears);
        $this->assertSame(0, $model->uniqueKeyChecks);
    }

    public function testDoesNotCleanCacheWhenWriteFails(): void
    {
        $model = new SaveTestModel();
        $this->assertTrue($model->save(['name' => 'Saved']));
        $this->assertSame(SaveTestModel::GENERATED_ID, $model->getInsertedUniqueId());

        $model->insertResult = false;

        $this->assertFalse($model->save(['name' => 'Rejected']));
        $this->assertSame(1, $model->cacheClears);
    }
}

final class SaveTestModel extends BaseModel
{
    public const GENERATED_ID = '123e4567-e89b-42d3-a456-426614174000';

    public array $writes = [];
    public array $existingRecords = [];
    public int $cacheClears = 0;
    public int $uniqueKeyChecks = 0;
    public bool $insertResult = true;

    public function __construct()
    {
        $this->primaryKey = 'id';
        $this->uniqueKey  = 'public_id';
        $this->insertID   = '0';
    }

    protected function shouldUpdate($row): bool
    {
        $id = is_array($row) ? ($row[$this->primaryKey] ?? null) : ($row->{$this->primaryKey} ?? null);

        return $id !== null && $id !== '';
    }

    public function insert($row = null, bool $returnID = true)
    {
        $this->writes[] = ['insert', $row];
        $this->insertID = '0';

        if ($this->insertResult) {
            $this->insertID = '42';
        }

        return $this->insertResult;
    }

    public function update($id = null, $row = null): bool
    {
        $this->writes[] = ['update', $id, $row];

        return true;
    }

    public function asArray()
    {
        return $this;
    }

    public function withDeleted(bool $val = true)
    {
        return $this;
    }

    public function find($id = null)
    {
        return $this->existingRecords[$id] ?? null;
    }

    public function where($key, $value = null)
    {
        return $this;
    }

    public function countAllResults(bool $reset = true, bool $test = false)
    {
        $this->uniqueKeyChecks++;

        return 0;
    }

    public function generateUuidV4(): string
    {
        return self::GENERATED_ID;
    }

    protected function cleanRelatedCache(): void
    {
        $this->cacheClears++;
    }
}
