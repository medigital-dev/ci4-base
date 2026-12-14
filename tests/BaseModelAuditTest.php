<?php

use MedigitalDev\Ci4Base\Models\BaseModel;
use PHPUnit\Framework\TestCase;

final class BaseModelAuditTest extends TestCase
{
    public function testAuditUserIsDisabledByDefault(): void
    {
        $model = new AuditTestModel();

        $this->assertSame(
            ['data' => ['created_by' => 3]],
            $model->applyCreatedBy(['data' => ['created_by' => 3]])
        );
        $this->assertSame(
            ['data' => ['updated_by' => 3]],
            $model->applyUpdatedBy(['data' => ['updated_by' => 3]])
        );
        $this->assertSame(
            ['deleted_at' => 'now'],
            $model->applyDeletedBy(['deleted_at' => 'now'])
        );
    }

    public function testInsertAndUpdateCallbacksUseShieldUserId(): void
    {
        $model = new AuditTestModel();
        $model->enableAuditUser();

        $this->assertSame(
            ['data' => ['created_by' => 17, 'updated_by' => 17]],
            $model->applyCreatedBy(['data' => ['created_by' => 3]])
        );
        $this->assertSame(
            ['data' => ['updated_by' => 17]],
            $model->applyUpdatedBy(['data' => ['updated_by' => 3]])
        );
    }

    public function testAuditFieldsAreOnlySetWhenAllowed(): void
    {
        $model = new AuditTestModel();
        $model->enableAuditUser();
        $model->allowOnlyName();

        $this->assertSame(
            ['data' => ['name' => 'Ada']],
            $model->applyCreatedBy(['data' => ['name' => 'Ada']])
        );
        $this->assertSame(
            ['deleted_at' => 'now'],
            $model->applyDeletedBy(['deleted_at' => 'now'])
        );
    }

    public function testSoftDeleteDataIncludesShieldUserId(): void
    {
        $model = new AuditTestModel();
        $model->enableAuditUser();

        $this->assertSame(
            ['deleted_at' => 'now', 'deleted_by' => 17],
            $model->applyDeletedBy(['deleted_at' => 'now'])
        );
    }

    public function testInitializePreservesAndAddsCallbacks(): void
    {
        $model = new AuditTestModel();
        $model->initializeModel();

        $this->assertSame(
            ['generateUuidIfEmpty', 'setCreatedBy'],
            $model->insertCallbacks()
        );
        $this->assertSame(
            ['customUpdate', 'setUpdatedBy'],
            $model->updateCallbacks()
        );
    }
}

final class AuditTestModel extends BaseModel
{
    protected $allowedFields = ['created_by', 'updated_by', 'deleted_by'];
    protected $beforeInsert = ['generateUuidIfEmpty'];
    protected $beforeUpdate = ['customUpdate'];

    public function __construct()
    {
    }

    protected function currentUserId(): int|string|null
    {
        return 17;
    }

    public function applyCreatedBy(array $eventData): array
    {
        return $this->setCreatedBy($eventData);
    }

    public function applyUpdatedBy(array $eventData): array
    {
        return $this->setUpdatedBy($eventData);
    }

    public function applyDeletedBy(array $data): array
    {
        return $this->setDeletedBy($data);
    }

    public function allowOnlyName(): void
    {
        $this->allowedFields = ['name'];
    }

    public function enableAuditUser(): void
    {
        $this->useAuditUser = true;
    }

    public function initializeModel(): void
    {
        $this->initialize();
    }

    public function insertCallbacks(): array
    {
        return $this->beforeInsert;
    }

    public function updateCallbacks(): array
    {
        return $this->beforeUpdate;
    }
}
