# Dokumentasi Lengkap BaseModel

`MedigitalDev\Ci4Base\Models\BaseModel` memperluas `CodeIgniter\Model` dengan UUID, audit Shield, upsert tunggal dan massal, cache terkait, mini-DSL pencarian, soft delete, serta relasi JOIN.

## Daftar isi

- [Persyaratan dan instalasi](#persyaratan-dan-instalasi)
- [Konfigurasi model](#konfigurasi-model)
- [Konfigurasi tabel dan migrasi](#konfigurasi-tabel-dan-migrasi)
- [Audit pengguna](#audit-pengguna)
- [Mini-DSL](#mini-dsl)
- [Simpan satu record](#simpan-satu-record)
- [Cari dan hapus data](#cari-dan-hapus-data)
- [Simpan massal](#simpan-massal)
- [UUID dan cache](#uuid-dan-cache)
- [Relasi dan JOIN](#relasi-dan-join)
- [Method publik](#method-publik)
- [Method terlindungi dan internal](#method-terlindungi-dan-internal)
- [Return, error, dan transaksi](#return-error-dan-transaksi)

---

## Persyaratan dan instalasi

Persyaratan package:

- PHP `^8.1`
- CodeIgniter 4 `^4.4`
- CodeIgniter Shield `^1.4`

Pasang package dari direktori project CodeIgniter:

```bash
composer require medigital-dev/ci4-base
```

Pastikan namespace dapat dimuat oleh Composer dan Shield sudah dikonfigurasi. Hanya implementasi audit yang membaca `auth()->id()`; fungsi model lainnya tetap dapat dipakai tanpa audit aktif.

Contoh penggunaannya:

```php
use MedigitalDev\Ci4Base\Models\BaseModel;

$model = new StudentModel();
```

---

## Konfigurasi model

```php
<?php

namespace App\Models;

use MedigitalDev\Ci4Base\Models\BaseModel;

class StudentModel extends BaseModel
{
    protected $table         = 'students';
    protected $primaryKey    = 'id';
    protected $allowedFields = [
        'name',
        'email',
        'school_id',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $useTimestamps = true;
    protected $useSoftDeletes = true;
    protected $deletedField   = 'deleted_at';
    protected $createdField   = 'created_at';
    protected $updatedField   = 'updated_at';

    // Opsional: kolom unik yang otomatis diisi UUID v4.
    protected $uniqueKey = 'uuid';

    // Opsional: relasi default.
    protected array $relations = [
        ['schools s', 's.id = students.school_id', 'left'],
    ];

    // Opsional: bersihkan cache dengan prefix ini setelah save, upsert, bulk, atau delete.
    protected ?string $cachePrefix = 'students_';

    // Opsional: aktifkan restore terhadap record yang sudah soft-deleted.
    protected bool $restoreSoftDeleted = false;

    protected $validationRules = [
        'name'  => 'required|max_length[255]',
        'email' => 'required|valid_email|max_length[255]',
    ];
}
```

Konfigurasi dasarnya:

| Properti | Tujuan |
|---|---|
| `$table` | Nama tabel utama |
| `$primaryKey` | Nama primary key, default CI4 tetap dapat diikuti |
| `$allowedFields` | Kolom yang boleh ditulis oleh insert/update/bulk |
| `$uniqueKey` | Kolom unik yang otomatis diisi UUID |
| `$relations` | JOIN default |
| `$cachePrefix` | Prefix cache yang dibersihkan ketika data berubah |
| `$cleanCacheOnSave` | Aktif/nonaktif pembersihan cache otomatis |
| `$restoreSoftDeleted` | Izinkan upsert/bulk meng-restore dan memperbarui record soft-deleted |
| `$createdByField` | Kolom audit pembuat |
| `$updatedByField` | Kolom audit pengubah |
| `$deletedByField` | Kolom audit penghapus |
| `$useAuditUser` | Aktifkan pengisian field audit pengguna; default `false` |
| `$protectCreatedBy` | Cegah field `$createdByField` berubah saat update; default `true` |

Audit tidak aktif secara default. Untuk mengaktifkannya, set `$useAuditUser = true`. Field audit hanya diisi jika field tersebut juga terdaftar dalam `$allowedFields`.

Jika model turunan mengoverride `initialize()`, wajib memanggil `parent::initialize()`:

```php
protected function initialize(): void
{
    parent::initialize();
    // Callback tambahan milik model turunan.
}
```

Tanpa pemanggilan tersebut, callback audit dan penambahan `$uniqueKey` ke `$allowedFields` tidak dijalankan.

---

## Konfigurasi tabel dan migrasi

Contoh migration MySQL atau CI4 Forge:

```php
$this->forge->addField([
    'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
    'uuid'       => ['type' => 'VARCHAR', 'constraint' => 36],
    'name'       => ['type' => 'VARCHAR', 'constraint' => 255],
    'email'      => ['type' => 'VARCHAR', 'constraint' => 255],
    'school_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
    'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
    'updated_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
    'deleted_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
    'created_at' => ['type' => 'DATETIME', 'null' => true],
    'updated_at' => ['type' => 'DATETIME', 'null' => true],
    'deleted_at' => ['type' => 'DATETIME', 'null' => true],
]);

$this->forge->addPrimaryKey('id');
$this->forge->addUniqueKey('uuid');
$this->forge->addUniqueKey('email');
$this->forge->createTable('students');
```

Tambahkan UNIQUE constraint pada `$uniqueKey` (dan pada kolom pencocokan lain yang harus unik). Pemeriksaan UUID di aplikasi tidak mencegah benturan konkuren. `upsert()` mencoba ulang proses satu kali setelah `DatabaseException`; jika percobaan ulang juga gagal, exception diteruskan.

---

## Audit pengguna

Audit pengguna bersifat opt-in: set `$useAuditUser = true` agar BaseModel mengisi field audit saat insert, update, dan soft delete. Nilai default-nya `false`.

| Operasi | Field | Perilaku |
|---|---|---|
| Insert melalui `insert()`, `save()`, atau `upsert()` | `$createdByField`, `$updatedByField` | ID pengguna saat ini |
| Update melalui `update()`, `save()`, atau `upsert()` | `$updatedByField` | ID pengguna saat ini |
| `bulkSaveData()` | Field insert/update yang sesuai | Diisi manual karena operasi batch tidak memicu event model |
| Soft delete melalui `delete()` / `deleteBy()` | `$deletedByField` | ID pengguna saat ini |

Nama field dapat diubah atau dinonaktifkan:

```php
protected ?string $createdByField = 'created_by';
protected ?string $updatedByField = 'updated_by';
protected ?string $deletedByField = 'deleted_by';

// Contoh menonaktifkan audit update:
protected ?string $updatedByField = null;

// Contoh mengganti nama:
protected ?string $createdByField = 'dibuat_oleh';
```

Field hanya ditulis jika:

1. nama field tidak `null`;
2. nama field tercantum di `$allowedFields`;
3. `auth()->id()` mengembalikan nilai.

Untuk job CLI/cron atau sumber pengguna khusus, override `currentUserId()`. Default mengembalikan ID pengguna Shield yang sedang login, atau `null` bila fungsi `auth()` tidak tersedia atau tidak ada pengguna login:

```php
protected function currentUserId(): int|string|null
{
    return is_cli() ? 1 : parent::currentUserId(); // 1 = ID pengguna sistem
}
```

`insertBatch()` dan `updateBatch()` yang dipanggil langsung tidak mengisi audit melalui BaseModel. Hard delete tidak mengisi `deleted_by`.

Saat `$useAuditUser` aktif, `$protectCreatedBy = true` (default) membuang `$createdByField` dari data update agar nilai pembuat tidak tertimpa. Set ke `false` hanya bila aplikasi memang mengizinkan perubahan tersebut. Saat restore soft-deleted, `deleted_at` di-set `null`; `deleted_by` juga di-set `null` bila audit aktif dan field tersebut diizinkan.

---

## Mini-DSL

Terdapat dua bentuk pola field:

- `|` berarti OR dalam satu grup.
- `&` berarti AND antar grup.

Contoh pola dan maknanya:

| Pola | Makna |
|---|---|
| `email\|username` | `email = nilai OR username = nilai` |
| `status&role` | `status = nilai AND role = nilai` |
| `email\|username&school_id` | `(email = ... OR username = ...) AND school_id = ...` |

Contoh `whereBy()`:

```php
$students
    ->whereBy('email|username', 'budi')
    ->findAll();
```

Perlu diperhatikan bahwa `whereBy()` dan `findBy()` mengisi setiap field dengan satu nilai yang sama.

Untuk `upsert()` dan `bulkSaveData()`, pola dipasangkan langsung dengan field pada data baris. Setiap grup OR dapat mengambil nilai berbeda dan tidak boleh seluruhnya kosong.

Contoh pencocokan:

```php
$result = $students->upsert(
    [
        'email' => 'budi@example.com',
        'name'  => 'Budi Santoso',
    ],
    whereKey: 'email|username',
);
```

Gunakan pola yang dibentuk dari kode aplikasi, bukan input pengguna mentah.

---

## Simpan satu record

### `save(array|object $row): bool`

Override method bawaan CI4.

Perilaku:

- menghasilkan UUID hanya saat CI4 menentukan operasi sebagai INSERT, `$uniqueKey` adalah string non-kosong, dan nilainya belum ada pada row;
- menentukan INSERT/UPDATE memakai `shouldUpdate()` CI4, sama seperti keputusan `parent::save()`;
- pada UPDATE tidak mencari atau mengisi otomatis `$uniqueKey` dari record database; field unique key yang secara eksplisit disertakan dalam row tetap mengikuti perilaku update CI4 dan `$allowedFields`;
- menjalankan callback insert/update CI4;
- memanggil pembersihan cache jika `parent::save()` mengembalikan `true`;
- melacak UUID insert untuk `getInsertedUniqueId()` jika row dapat ditulis.

```php
$saved = $students->save([
    'name'  => 'Budi',
    'email' => 'budi@example.com',
]);

if (!$saved) {
    var_export($students->errors());
}
```

Update object atau array yang memiliki primary key:

```php
$saved = $students->save([
    'id'    => 7,
    'name'  => 'Budi Santoso',
    'email' => 'budi@example.com',
]);
```

Jika `$uniqueKey` kosong saat INSERT, BaseModel menambahkan UUID ke array atau object sebelum memanggil CI4. Untuk `CodeIgniter\Entity\Entity`, UUID hanya dibuat jika Entity memiliki perubahan; Entity tanpa perubahan dan array kosong tidak mendapat UUID otomatis. Operasi no-op tetap mengikuti return CI4 dan tidak mengubah tracker UUID.

### `upsert(array $data, ?string $whereKey = null, ?string $return = null): mixed`

Mencari record dan memilih insert atau update.

Urutan pencarian:

1. pola `$whereKey`, jika diberikan;
2. primary key di `$data`;
3. `$uniqueKey` di `$data`.

Jika `$whereKey` cocok dengan lebih dari satu record, exception `RuntimeException` dilempar. Jika cocok satu record, primary key existing dipakai untuk update. Jika ada primary key pada data yang berbeda dengan primary key existing, upsert gagal.

Default return:

```php
$result = $students->upsert([
    'email' => 'budi@example.com',
    'name'  => 'Budi',
]);

// Insert berhasil:
[
    'success' => true,
    'status'  => 'inserted',
    'data'    => [...],
]

// Update berhasil:
[
    'success' => true,
    'status'  => 'updated',
    'data'    => [...],
]

// Gagal:
[
    'success' => false,
    'status'  => 'failed',
    'message' => [...],
    'data'    => [...],
]
```

Contoh pencocokan melalui `$whereKey`:

```php
$result = $students->upsert(
    [
        'email'     => 'budi@example.com',
        'username'  => 'budi',
        'name'      => 'Budi',
        'school_id' => 2,
    ],
    whereKey: 'email|username',
);
```

Semua field pada pola `$whereKey` harus ada sebagai key array. Field kosong dalam satu grup OR dilewati. Jika seluruh field dalam grup kosong, method gagal.

Return satu field:

```php
$id = $students->upsert(
    ['email' => 'budi@example.com', 'name' => 'Budi'],
    whereKey: 'email',
    return: 'id',
);

$uuid = $students->upsert(
    ['email' => 'budi@example.com', 'name' => 'Budi'],
    whereKey: 'email',
    return: 'uuid',
);
```

`$return` dapat berupa key di `$data`, primary key, unique key, atau nama di `$allowedFields`. Return yang tidak dikenal menghasilkan `InvalidArgumentException` sebelum penulisan database. Jika `$return` digunakan dan upsert gagal, hasil langsungnya `null`, sehingga gunakan pemanggilan tanpa `$return` bila perlu membaca status dan pesan kegagalan pada array hasil.

Record soft-deleted ikut dicari, baik melalui `$whereKey`, primary key, maupun `$uniqueKey`. Jika record cocok ditemukan:

- Default `$restoreSoftDeleted = false`: upsert mengembalikan gagal.
- Jika `true`: kolom `$deletedField` di-set `null` dan data di-update; `deleted_by` juga direset bila audit aktif.
- Untuk restore melalui `upsert()`, `$deletedField` harus tercantum di `$allowedFields` agar nilai `null` tidak dibuang oleh filter CI4.

Urutan pencarian tepatnya: jika `$whereKey` diberikan, cari dengan pola tersebut lalu fallback ke `$uniqueKey` (primary key di `$data` tidak diperiksa terpisah, kecuali dijadikan bagian pola). Jika `$whereKey` tidak diberikan, cari berdasarkan primary key di `$data`, lalu fallback ke `$uniqueKey`.

`upsert()` mencoba ulang sekali setelah `DatabaseException`. Ini berguna untuk menangani benturan insert konkuren, tetapi exception kedua tetap diteruskan sehingga kesalahan database lain tidak disembunyikan.

### `saveData(array $data, ?string $whereKey = null, ?string $return = null): mixed`

Alias lama/deprecated untuk `upsert()`. Tetap dipertahankan sebagai kompatibilitas.

```php
$data = $students->saveData(
    ['email' => 'budi@example.com', 'name' => 'Budi'],
    whereKey: 'email',
);
```

Format sukses adalah array data atau satu field yang dipilih melalui `$return`. Format gagal adalah:

```php
[
    'success' => false,
    'message' => [...],
    'data'    => [...],
]
```

### `insertData(array $data, ?string $whereKey = null, bool $returnId = false): array|string|int|bool`

Wrapper compatibility di atas `upsert()`.

```php
$ok = $students->insertData([
    'email' => 'budi@example.com',
    'name'  => 'Budi',
]);

$id = $students->insertData(
    ['email' => 'budi@example.com', 'name' => 'Budi'],
    whereKey: 'email',
    returnId: true,
);
```

Aturan return:

- gagal: array `['success' => false, ...]`;
- sukses dan `$returnId = false`: `true`;
- sukses dan `$returnId = true`: unique key jika model memiliki `$uniqueKey`, atau primary key jika tidak.

---

## Cari dan hapus data

### `whereBy(string $field, ?string $value = null)`

Membangun kondisi query berantai.

```php
$students
    ->whereBy('email|username', 'budi')
    ->findAll();

$students
    ->whereBy('status&role', 'active')
    ->findAll();
```

Jika pola kosong atau tidak valid, method melempar `InvalidArgumentException`.

### `findBy(...)`

```php
public function findBy(
    string $whereBy,
    ?string $value = null,
    string $returnField = '*'
): array|string|null
```

Contoh:

```php
$student = $students->findBy('email', 'budi@example.com');
$id = $students->findBy('email', 'budi@example.com', 'id');
$name = $students->findBy('email|username', 'budi', 'name');
```

Mengembalikan `null` jika tidak ditemukan. `$returnField = '*'` mengembalikan seluruh row.

### `findAllBy(...)`

```php
public function findAllBy(
    string $whereBy,
    ?string $value = null,
    string $returnField = '*'
): ?array
```

Contoh:

```php
$rows = $students->findAllBy('status&school_id', 'active');
$names = $students->findAllBy('school_id', '2', 'name');
```

Jika return field berupa satu kolom, nilai dikembalikan dengan `array_column()`. Mengembalikan `null` jika tidak ada hasil.

Catatan: `school_id` dan `status` pada pola ini akan menerima nilai yang sama. Gunakan pola ini hanya bila memang satu nilai dipakai untuk semua field.

### `countBy(string $whereBy, ?string $value = null): int`

```php
$total = $students->countBy('school_id', '2');
```

Kondisi dibangun melalui `whereBy()`, kemudian CI4 `countAllResults()` dijalankan.

### `deleteBy(string $whereBy, ?string $value = null): bool`

```php
$deleted = $students->deleteBy('email', 'budi@example.com');
```

Dengan `$useSoftDeletes = true`, ini menjalankan soft delete. Dengan soft delete nonaktif, record dihapus permanen menurut perilaku CI4. Cache dibersihkan jika hasil delete bernilai true.
CI4 menolak soft delete tanpa klausa `where` atau `like`; `deleteBy()` membangun klausa `where` sebelum menghapus. Return tetap `true` bila operasi berhasil dijalankan meskipun tidak ada row yang cocok.

### `search(array|string $fields, string $keyword): static`

Membagi keyword pada whitespace, lalu:

- keyword dalam satu field digabung dengan AND;
- field yang berbeda digabung dengan OR.

```php
$students
    ->search(['name', 'email', 'address'], 'budi jakarta')
    ->findAll();
```

Kondisi SQL kira-kira:

```sql
(name LIKE '%budi%' AND name LIKE '%jakarta%')
OR (email LIKE '%budi%' AND email LIKE '%jakarta%')
OR (address LIKE '%budi%' AND address LIKE '%jakarta%')
```

Keyword kosong hanya mengembalikan object model tanpa menambahkan kondisi.

---

## Simpan massal

### `bulkSaveData(...)`

```php
public function bulkSaveData(
    array $rows,
    ?string $matchField = null,
    int $batchSize = 500,
    bool $strict = true
): array
```

Contoh:

```php
$result = $students->bulkSaveData(
    [
        ['email' => 'budi@example.com', 'name' => 'Budi'],
        ['email' => 'siti@example.com', 'name' => 'Siti'],
    ],
    matchField: 'email',
    batchSize: 500,
    strict: true,
);
```

Return:

```php
[
    'inserted' => 2,
    'updated'  => 0,
    'skipped'  => 0,
    'rejected' => [],
]
```

Definisi hasil:

| Key | Arti |
|---|---|
| `inserted` | Jumlah row baru yang diinsert |
| `updated` | Jumlah record existing yang diupdate |
| `skipped` | Duplikat dalam input atau row ditolak pada mode non-strict |
| `rejected` | Key/index asli baris yang ditolak |

Jika `$matchField = null` atau string kosong, semua baris diperlakukan sebagai insert dan tidak ada pencarian existing maupun deduplikasi antarbaris.

Pola `$matchField` mendukung mini-DSL:

```php
$model->bulkSaveData($rows, 'email|username&school_id');
```

Aturan pencocokan:

- pola kosong atau `null` menjadikan operasi insert-only (tidak mencari record existing);
- kandidat existing diambil menggunakan field pada grup AND pertama, lalu kecocokan seluruh grup diperiksa di PHP;
- nilai dinormalisasi `trim()` dan `lowercase()` untuk pencocokan di PHP secara default;
- nilai kosong tidak pernah dipakai untuk pencocokan;
- semua grup AND harus cocok;
- dalam satu grup OR, cukup salah satu field cocok;
- setiap baris harus memiliki setidaknya satu nilai tidak kosong pada setiap grup OR;
- satu baris tidak boleh cocok dengan lebih dari satu record;
- baris soft-deleted ditolak kecuali `$restoreSoftDeleted = true`;
- saat `$matchField` digunakan, baris baru yang memiliki identitas pencocokan sama digabung dengan baris terakhir menang; identitas untuk setiap grup dibuat dari field pertama yang terisi pada grup tersebut.

Normalisasi pencocokan di PHP dapat dioverride:

```php
protected function normalizeMatchValue(mixed $value): string
{
    return trim((string) $value); // Pertahankan case jika collation database case-sensitive.
}
```

Baris diproses dalam satu transaksi database:

- semua kolom disaring berdasarkan `$allowedFields`;
- primary key, unique key, dan deleted field ditambahkan ke daftar kolom yang diperbolehkan secara otomatis;
- baris yang tidak memiliki kolom setelah penyaringan dibuang;
- `insertBatch()` dan `updateBatch()` dikelompokkan berdasarkan struktur kolom;
- setiap batch memakai ukuran `$batchSize`;
- rollback dijalankan jika insert/update batch gagal.

`$strict = true`:

- baris ditolak akan melempar `RuntimeException`;
- transaksi belum dimulai untuk penolakan validasi.

`$strict = false`:

- baris ditolak masuk ke `rejected`;
- baris ditolak juga dihitung pada `skipped`;
- record lain yang valid tetap diproses.

Keadaan `$allowedFields = []` akan melempar `LogicException` karena bulk method tidak dapat menyaring mass assignment. Baris input yang bukan array atau pola yang salah format menghasilkan `InvalidArgumentException`. Dalam mode non-strict, baris yang ditolak dihitung sebagai `skipped`, sementara key/index aslinya dicatat di `rejected`.

---

## UUID dan cache

### `generateUuidV4(): string`

Menghasilkan UUID v4 format `xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx` tanpa dependency tambahan.

```php
$uuid = $students->generateUuidV4();
```

### `$uniqueKey`

Jika model memiliki `$uniqueKey`, BaseModel mengisi UUID pada insert:

- `save()` memastikan key ada pada data dan menghasilkan jika kosong;
- `upsert()` menghasilkan jika key data kosong;
- `bulkSaveData()` menghasilkan untuk setiap row baru.
- `initialize()` menambahkan unique key ke `$allowedFields` jika allowed fields tidak kosong.

UUID harus unik. Pembuatan UUID juga memanggil pengecekan tabel:

```php
$this->withDeleted()->where($key, $id)->countAllResults()
```

Pengecekan ini termasuk record soft-deleted.

### `getInsertedUniqueId(): ?string`

Mengembalikan unique key dari penulisan insert terakhir yang berhasil dan dilacak melalui `save()`, `upsert()`, `saveData()`, atau `insertData()`.

```php
$students->save(['name' => 'Budi']);
$uuid = $students->getInsertedUniqueId();
```

Mengembalikan `null` jika:

- model tidak memiliki `$uniqueKey`;
- penulisan terakhir yang berhasil dan dilacak adalah update;
- tidak ada insert ID yang dapat digunakan untuk pencarian fallback.

Kegagalan write tidak mengganti tracker dari write berhasil sebelumnya. Jika insert dilakukan langsung melalui `insert()` bawaan, tracker membandingkan insert ID dan mencoba mencari unique key melalui primary key/insert ID.

### `cleanRelatedCache()`

Cache dibersihkan otomatis setelah operasi wrapper penulisan berhasil apabila `$cleanCacheOnSave = true`. Nilai default `$cleanCacheOnSave` adalah `true`, tetapi pembersihan tetap nonaktif bila `$cachePrefix` bernilai `null` (default).

```php
protected ?string $cachePrefix = 'students_';
```

BaseModel memanggil:

```php
cache()->deleteMatching($cachePrefix . '*');
```

Jika `$cachePrefix = null`, tidak ada cache yang dibersihkan. Handler cache yang tidak mendukung `deleteMatching()` dilewati. Method `insert()`, `update()`, `delete()`, `insertBatch()`, atau `updateBatch()` yang dipanggil langsung tidak otomatis memanggil pembersihan cache BaseModel.

Untuk strategi khusus, override protected method:

```php
protected function cleanRelatedCache(): void
{
    cache()->delete('students_list');
    cache()->delete('students_total');
}
```

Method yang otomatis memanggil pembersihan cache:

- `upsert()`;
- `save()`;
- `saveData()`;
- `insertData()`;
- `bulkSaveData()`;
- `deleteBy()`.

---

## Relasi dan JOIN

### `$relations`

Format:

```php
protected array $relations = [
    ['schools s', 's.id = students.school_id', 'left'],
];
```

Setiap entry berisi:

1. table beserta alias opsional;
2. kondisi JOIN;
3. tipe JOIN.

Tipe default adalah `left`.

### `withRelations(): static`

Menambahkan semua relasi default:

```php
$students->withRelations()->findAll();
```

### `relations(array|string $relations): static`

Menambahkan relasi hanya untuk query saat ini, tanpa relasi default:

```php
$students
    ->relations([
        ['schools s', 's.id = students.school_id', 'left'],
        ['departments d', 'd.id = s.department_id', 'left'],
    ])
    ->findAll();
```

String shorthand memakai JOIN `left` dengan kondisi kosong:

```php
$students->relations('schools')->findAll();
```

Gunakan shorthand hanya bila kondisi JOIN sudah dapat dibangun oleh query builder atau perlu diverifikasi pada skema database.

### `withAllRelations(array|string $relations): static`

Menggabungkan relasi default dan relasi tambahan:

```php
$students
    ->withAllRelations([
        ['cities c', 'c.id = s.city_id', 'left'],
    ])
    ->findAll();
```

JOIN dibangun melalui `safeJoin()`. Alias yang sudah pernah ditambahkan tidak ditambahkan dua kali. State JOIN direset setelah `findAll()`, `first()`, dan `countAllResults()`.
Untuk `countAllResults(false)`, state alias tidak direset karena query builder juga tidak diminta reset.

Override relasi dapat dibuat dengan method:

```php
protected array $relations = [
    ['orders o', 'o.student_id = students.id', 'left'],
];
```

---

## Method publik

| Method | Fungsi |
|---|---|
| `initialize()` | Dipanggil CI4; menambah callback audit dan unique key |
| `whereBy()` | Membuat where OR/AND berantai |
| `upsert()` | Insert atau update satu record |
| `save()` | Override save CI4 dengan UUID/cache/tracking |
| `saveData()` | Wrapper lama/deprecated di atas upsert |
| `insertData()` | Wrapper insert/upsert dengan return boolean atau ID |
| `bulkSaveData()` | Upsert massal dalam transaksi |
| `generateUuidV4()` | Membuat UUID v4 |
| `getInsertedUniqueId()` | Mengambil UUID dari insert terakhir |
| `findBy()` | Mencari satu record berdasarkan pola |
| `findAllBy()` | Mencari banyak record berdasarkan pola |
| `countBy()` | Menghitung record berdasarkan pola |
| `deleteBy()` | Soft/hard delete berdasarkan pola |
| `withRelations()` | Menambah relasi default |
| `relations()` | Menambah relasi query khusus |
| `withAllRelations()` | Menggabungkan relasi default dan khusus |
| `findAll()` | Override findAll yang mereset state JOIN |
| `first()` | Override first yang mereset state JOIN |
| `countAllResults()` | Override count yang mereset state JOIN |
| `search()` | Membuat pencarian keyword pada satu atau banyak kolom |

Seluruh method bawaan `CodeIgniter\Model` juga dapat dipakai langsung, seperti `where()`, `like()`, `find()`, `insert()`, `update()`, `delete()`, `insertBatch()`, dan `updateBatch()`.

---

## Method terlindungi dan internal

Method berikut dapat dioverride atau dipakai dalam model turunan:

| Method | Akses | Tujuan |
|---|---|---|
| `initialize()` | protected | Pasang callback dan unique key |
| `setCreatedBy()` | protected | Isi audit pembuat |
| `setUpdatedBy()` | protected | Isi audit pengubah |
| `setDeletedBy()` | protected | Isi audit soft delete |
| `currentUserId()` | protected | Sumber ID pengguna |
| `isBlankMatchValue()` | protected | Deteksi nilai kosong saat pencocokan |
| `normalizeMatchValue()` | protected | Normalisasi pencocokan bulk |
| `cleanRelatedCache()` | protected | Strategi cache |
| `doDelete()` | protected | Override soft/hard delete CI4 |
| `resetJoinState()` | protected | Reset alias JOIN |
| `extractAlias()` | protected | Ekstraksi alias table |
| `safeJoin()` | protected | JOIN tanpa duplikasi |
| `normalizeRelations()` | protected | Normalisasi bentuk relasi |

Method privat digunakan sebagai helper implementasi dan tidak dijamin menjadi API publik:

- `appendCallback()`;
- `setAuditUser()`;
- `performUpsert()`;
- `trackInsertedUniqueKey()`;
- `upsertFailure()`;
- `lastErrors()`;
- `assertReturnKey()`;
- `allowedColumnMap()`;
- `loadExistingIndex()`;
- `groupRowsBySignature()`;
- `parseMatchPattern()`;
- `buildMiniDslWhere()`;
- `generateUniqueKey()`.

---

## Return, error, dan transaksi

Untuk satu record:

- `save()` mengembalikan `bool`;
- `upsert()` mengembalikan array standar atau satu field melalui `$return`;
- `saveData()` mengembalikan data, field, atau array gagal;
- `insertData()` mengembalikan `true`, ID, atau array gagal.

Jika insert/update gagal, BaseModel mencoba mengambil detail dengan `$this->errors()`. Jika tidak ada error validasi, pesan database diambil dari `$this->db->error()`.

Untuk bulk:

- validasi pola/baris dapat menghasilkan `InvalidArgumentException`;
- `$allowedFields` kosong dapat menghasilkan `LogicException`;
- pencocokan strict atau kegagalan batch dapat menghasilkan `RuntimeException`;
- semua batch dijalankan dalam transaksi dan rollback pada exception.

Validasi disarankan dilakukan pada:

- `$validationRules` untuk insert/update CI4;
- field yang dipakai `$matchField` atau `$whereKey`;
- UNIQUE constraint pada database untuk `$uniqueKey` atau key lainnya.
