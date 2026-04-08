<?php
require_once 'config/db.php';

class PelanggaranModel
{
    private $db;

    public function __construct()
    {
        $this->db = getDBConnection();
        $this->ensureSchemaConsistency();
    }

    private function ensureSchemaConsistency()
    {
        $tables = [
            'pelanggaran' => [
                'keterangan' => "TEXT DEFAULT NULL",
                'created_at' => "DATETIME DEFAULT CURRENT_TIMESTAMP",
                'updated_at' => "DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP",
                'deleted_at' => "DATETIME DEFAULT NULL",
                'created_by' => "INT DEFAULT 1"
            ],
            'siswa' => [
                'poin' => "INT DEFAULT 0",
                'deleted_at' => "DATETIME DEFAULT NULL",
                'status' => "VARCHAR(20) DEFAULT 'Aktif'"
            ]
        ];

        foreach ($tables as $table => $columns) {
            foreach ($columns as $column => $definition) {
                try {
                    $this->db->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
                } catch (PDOException $e) {
                    // Ignore if column already exists
                }
            }
        }

        // Additional data cleanup
        try {
            $this->db->exec("UPDATE siswa SET status = 'Aktif' WHERE status IS NULL OR status = ''");
            $this->db->exec("UPDATE siswa SET poin = 0 WHERE poin IS NULL");
        } catch (PDOException $e) {
            // Ignore if columns don't exist yet
        }
    }

    private function syncSiswaPoin($id_siswa)
    {
        try {
            $stmt = $this->db->prepare("
                UPDATE siswa 
                SET poin = (SELECT IFNULL(SUM(poin), 0) FROM pelanggaran WHERE id_siswa = :id_siswa AND deleted_at IS NULL)
                WHERE id = :id_siswa
            ");
            $stmt->bindParam(':id_siswa', $id_siswa);
            $stmt->execute();
        } catch (PDOException $e) {
            error_log("Failed to sync points for student $id_siswa: " . $e->getMessage());
        }
    }

    public function getAllPelanggaran()
    {
        // Query dengan JOIN untuk mendapatkan nama_siswa, kelas, dan nama_pelanggaran
        $query = "
            SELECT 
                p.id, 
                p.id_jenis_pelanggaran, 
                p.id_siswa, 
                p.poin,
                p.keterangan, 
                p.created_by, 
                p.created_at, 
                p.updated_at, 
                p.deleted_at,
                s.nama as nama_siswa,
                s.kelas as kelas,
                s.nis as nis_siswa,
                jp.nama_pelanggaran as nama_pelanggaran
            FROM pelanggaran p
            LEFT JOIN siswa s ON p.id_siswa = s.id
            LEFT JOIN jenis_pelanggaran jp ON p.id_jenis_pelanggaran = jp.id
            WHERE p.deleted_at IS NULL
            ORDER BY p.created_at DESC
        ";
        $stmt = $this->db->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPelanggaranBySiswaId($id_siswa)
    {
        $query = "
            SELECT 
                p.id, 
                p.id_jenis_pelanggaran, 
                p.id_siswa, 
                p.poin,
                p.keterangan, 
                p.created_by, 
                p.created_at, 
                p.updated_at, 
                p.deleted_at,
                s.nama as nama_siswa,
                s.kelas as kelas,
                s.nis as nis_siswa,
                jp.nama_pelanggaran as nama_pelanggaran
            FROM pelanggaran p
            LEFT JOIN siswa s ON p.id_siswa = s.id
            LEFT JOIN jenis_pelanggaran jp ON p.id_jenis_pelanggaran = jp.id
            WHERE p.id_siswa = :id_siswa AND p.deleted_at IS NULL
            ORDER BY p.created_at DESC
        ";
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':id_siswa', $id_siswa);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPelanggaranById($id)
    {
        $query = "
            SELECT 
                p.id, 
                p.id_jenis_pelanggaran, 
                p.id_siswa, 
                p.poin, 
                p.keterangan,
                p.created_by, 
                p.created_at, 
                p.updated_at, 
                p.deleted_at,
                s.nama as nama_siswa,
                s.kelas as kelas,
                s.nis as nis_siswa,
                jp.nama_pelanggaran as nama_pelanggaran
            FROM pelanggaran p
            LEFT JOIN siswa s ON p.id_siswa = s.id
            LEFT JOIN jenis_pelanggaran jp ON p.id_jenis_pelanggaran = jp.id
            WHERE p.id = :id AND p.deleted_at IS NULL
        ";
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':id', $id);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function addPelanggaran($id_jenis_pelanggaran, $id_siswa, $poin, $keterangan, $created_by)
    {
        $stmt = $this->db->prepare("INSERT INTO pelanggaran (id_jenis_pelanggaran, id_siswa, poin, keterangan, created_by, created_at, updated_at) VALUES (:id_jenis_pelanggaran, :id_siswa, :poin, :keterangan, :created_by, NOW(), NOW())");
        $stmt->bindParam(':id_jenis_pelanggaran', $id_jenis_pelanggaran);
        $stmt->bindParam(':id_siswa', $id_siswa);
        $stmt->bindParam(':poin', $poin);
        $stmt->bindParam(':keterangan', $keterangan);
        $stmt->bindParam(':created_by', $created_by);

        $success = $stmt->execute();
        if ($success) {
            $this->syncSiswaPoin($id_siswa);
        }
        return $success;
    }

    public function updatePelanggaran($id, $id_jenis_pelanggaran, $id_siswa, $poin, $keterangan)
    {
        // Ambil data lama untuk sinkronisasi poin siswa lama jika id_siswa berubah
        $oldData = $this->getPelanggaranById($id);
        $oldSiswaId = $oldData ? $oldData['id_siswa'] : null;

        $stmt = $this->db->prepare("UPDATE pelanggaran SET id_jenis_pelanggaran = :id_jenis_pelanggaran, id_siswa = :id_siswa, poin = :poin, keterangan = :keterangan, updated_at = NOW() WHERE id = :id");
        $stmt->bindParam(':id', $id);
        $stmt->bindParam(':id_jenis_pelanggaran', $id_jenis_pelanggaran);
        $stmt->bindParam(':id_siswa', $id_siswa);
        $stmt->bindParam(':poin', $poin);
        $stmt->bindParam(':keterangan', $keterangan);

        $success = $stmt->execute();
        if ($success) {
            $this->syncSiswaPoin($id_siswa);
            if ($oldSiswaId && $oldSiswaId != $id_siswa) {
                $this->syncSiswaPoin($oldSiswaId);
            }
        }
        return $success;
    }

    public function deletePelanggaran($id)
    {
        // Ambil id_siswa sebelum dihapus
        $p = $this->getPelanggaranById($id);
        if (!$p)
            return false;
        $id_siswa = $p['id_siswa'];

        $stmt = $this->db->prepare("UPDATE pelanggaran SET deleted_at = NOW() WHERE id = :id");
        $stmt->bindParam(':id', $id);

        $success = $stmt->execute();
        if ($success) {
            $this->syncSiswaPoin($id_siswa);
        }
        return $success;
    }
}
