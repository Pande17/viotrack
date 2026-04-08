<?php
require_once 'config/db.php';

class SiswaModel
{
    private $db;

    public function __construct()
    {
        $this->db = getDBConnection();
    }

    public function getAllSiswa()
    {
        $stmt = $this->db->prepare("
            SELECT s.*, 
                   o.nama as ortu_nama, o.hubungan as ortu_hubungan, o.no_telp as ortu_no_telp, o.pekerjaan as ortu_pekerjaan, o.alamat as ortu_alamat,
                   o.tempat_lahir as ortu_tempat_lahir, o.tanggal_lahir as ortu_tanggal_lahir,
                   (SELECT IFNULL(SUM(poin), 0) FROM pelanggaran WHERE id_siswa = s.id AND deleted_at IS NULL) as total_poin 
            FROM siswa s 
            LEFT JOIN ortu_wali o ON s.id_ortuWali = o.id
            WHERE s.deleted_at IS NULL
        ");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getSiswaById($id)
    {
        $stmt = $this->db->prepare("
            SELECT s.*, 
                   o.nama as ortu_nama, o.hubungan as ortu_hubungan, o.no_telp as ortu_no_telp, o.pekerjaan as ortu_pekerjaan, o.alamat as ortu_alamat,
                   o.tempat_lahir as ortu_tempat_lahir, o.tanggal_lahir as ortu_tanggal_lahir,
                   k_full.wali_kelas_nama,
                   (SELECT IFNULL(SUM(poin), 0) FROM pelanggaran WHERE id_siswa = s.id AND deleted_at IS NULL) as total_poin 
            FROM siswa s 
            LEFT JOIN ortu_wali o ON s.id_ortuWali = o.id
            LEFT JOIN (
                SELECT CONCAT(k.tingkat, ' ', k.jurusan, ' ', k.kelas) as full_name, g.nama as wali_kelas_nama
                FROM kelas k
                LEFT JOIN guru g ON k.wali_kelas = g.id
                WHERE k.deleted_at IS NULL
            ) k_full ON s.kelas = k_full.full_name
            WHERE s.id = :id AND s.deleted_at IS NULL
        ");
        $stmt->bindParam(':id', $id);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getSiswaByNIS($nis)
    {
        $stmt = $this->db->prepare("
            SELECT s.*, 
                   o.nama as ortu_nama, o.hubungan as ortu_hubungan, o.no_telp as ortu_no_telp, o.pekerjaan as ortu_pekerjaan, o.alamat as ortu_alamat,
                   o.tempat_lahir as ortu_tempat_lahir, o.tanggal_lahir as ortu_tanggal_lahir,
                   k_full.wali_kelas_nama,
                   (SELECT IFNULL(SUM(poin), 0) FROM pelanggaran WHERE id_siswa = s.id AND deleted_at IS NULL) as total_poin 
            FROM siswa s 
            LEFT JOIN ortu_wali o ON s.id_ortuWali = o.id
            LEFT JOIN (
                SELECT CONCAT(k.tingkat, ' ', k.jurusan, ' ', k.kelas) as full_name, g.nama as wali_kelas_nama
                FROM kelas k
                LEFT JOIN guru g ON k.wali_kelas = g.id
                WHERE k.deleted_at IS NULL
            ) k_full ON s.kelas = k_full.full_name
            WHERE s.nis = :nis AND s.deleted_at IS NULL
        ");
        $stmt->bindParam(':nis', $nis);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function addSiswa($nama, $nis, $kelas, $jurusan, $jenisKelamin, $tempat_lahir, $tanggal_lahir, $alamat, $email, $username, $password, $no_telp, $status, $ortuData)
    {
        try {
            $this->db->beginTransaction();
            $idOrtuWali = null;
            if (!empty($ortuData['nama'])) {
                $stmtOrtu = $this->db->prepare("INSERT INTO ortu_wali (nama, hubungan, no_telp, pekerjaan, alamat, tempat_lahir, tanggal_lahir) VALUES (:nama, :hubungan, :no_telp, :pekerjaan, :alamat, :tempat_lahir, :tanggal_lahir)");
                $stmtOrtu->execute([
                    ':nama' => $ortuData['nama'],
                    ':hubungan' => $ortuData['hubungan'] ?? '',
                    ':no_telp' => $ortuData['no_telp'] ?? '',
                    ':pekerjaan' => $ortuData['pekerjaan'] ?? '',
                    ':alamat' => $ortuData['alamat'] ?? '',
                    ':tempat_lahir' => $ortuData['tempat_lahir'] ?? '',
                    ':tanggal_lahir' => $ortuData['tanggal_lahir'] ?? null
                ]);
                $idOrtuWali = $this->db->lastInsertId();
            }

            $stmt = $this->db->prepare("INSERT INTO siswa (nama, nis, kelas, jurusan, jenis_kelamin, tempat_lahir, tanggal_lahir, alamat, email, username, password, no_telp, status, id_ortuWali, poin) VALUES (:nama, :nis, :kelas, :jurusan, :jenis_kelamin, :tempat_lahir, :tanggal_lahir, :alamat, :email, :username, :password, :no_telp, :status, :id_ortuWali, 0)");
            $stmt->bindParam(':nama', $nama);
            $stmt->bindParam(':nis', $nis);
            $stmt->bindParam(':kelas', $kelas);
            $stmt->bindParam(':jurusan', $jurusan);
            $stmt->bindParam(':jenis_kelamin', $jenisKelamin);
            $stmt->bindParam(':tempat_lahir', $tempat_lahir);
            $stmt->bindParam(':tanggal_lahir', $tanggal_lahir);
            $stmt->bindParam(':alamat', $alamat);
            $stmt->bindParam(':email', $email);
            $stmt->bindParam(':username', $username);
            $stmt->bindParam(':password', $password);
            $stmt->bindParam(':no_telp', $no_telp);
            $stmt->bindParam(':status', $status);
            $stmt->bindParam(':id_ortuWali', $idOrtuWali);
            $stmt->execute();

            $this->db->commit();
            return true;
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function updateSiswa($id, $nama, $nis, $kelas, $jurusan, $jenisKelamin, $tempat_lahir, $tanggal_lahir, $alamat, $email, $username, $password, $no_telp, $status, $ortuData, $id_ortuWali)
    {
        try {
            $this->db->beginTransaction();

            if (!empty($id_ortuWali)) {
                $stmtOrtu = $this->db->prepare("UPDATE ortu_wali SET nama = :nama, hubungan = :hubungan, no_telp = :no_telp, pekerjaan = :pekerjaan, alamat = :alamat, tempat_lahir = :tempat_lahir, tanggal_lahir = :tanggal_lahir, updated_at = NOW() WHERE id = :id");
                $stmtOrtu->execute([
                    ':nama' => $ortuData['nama'] ?? '',
                    ':hubungan' => $ortuData['hubungan'] ?? '',
                    ':no_telp' => $ortuData['no_telp'] ?? '',
                    ':pekerjaan' => $ortuData['pekerjaan'] ?? '',
                    ':alamat' => $ortuData['alamat'] ?? '',
                    ':tempat_lahir' => $ortuData['tempat_lahir'] ?? '',
                    ':tanggal_lahir' => $ortuData['tanggal_lahir'] ?? null,
                    ':id' => $id_ortuWali
                ]);
            } else if (!empty($ortuData['nama'])) {
                $stmtOrtu = $this->db->prepare("INSERT INTO ortu_wali (nama, hubungan, no_telp, pekerjaan, alamat, tempat_lahir, tanggal_lahir) VALUES (:nama, :hubungan, :no_telp, :pekerjaan, :alamat, :tempat_lahir, :tanggal_lahir)");
                $stmtOrtu->execute([
                    ':nama' => $ortuData['nama'],
                    ':hubungan' => $ortuData['hubungan'] ?? '',
                    ':no_telp' => $ortuData['no_telp'] ?? '',
                    ':pekerjaan' => $ortuData['pekerjaan'] ?? '',
                    ':alamat' => $ortuData['alamat'] ?? '',
                    ':tempat_lahir' => $ortuData['tempat_lahir'] ?? '',
                    ':tanggal_lahir' => $ortuData['tanggal_lahir'] ?? null
                ]);
                $id_ortuWali = $this->db->lastInsertId();
            }

            // Build query dynamically based on whether password is provided
            if (!empty($password)) {
                $stmt = $this->db->prepare("UPDATE siswa SET nama = :nama, nis = :nis, kelas = :kelas, jurusan = :jurusan, jenis_kelamin = :jenis_kelamin, tempat_lahir = :tempat_lahir, tanggal_lahir = :tanggal_lahir, alamat = :alamat, email = :email, username = :username, password = :password, no_telp = :no_telp, status = :status, id_ortuWali = :id_ortuWali, updated_at = NOW() WHERE id = :id");
                $stmt->bindParam(':password', $password);
            } else {
                $stmt = $this->db->prepare("UPDATE siswa SET nama = :nama, nis = :nis, kelas = :kelas, jurusan = :jurusan, jenis_kelamin = :jenis_kelamin, tempat_lahir = :tempat_lahir, tanggal_lahir = :tanggal_lahir, alamat = :alamat, email = :email, username = :username, no_telp = :no_telp, status = :status, id_ortuWali = :id_ortuWali, updated_at = NOW() WHERE id = :id");
            }
            $stmt->bindParam(':id', $id);
            $stmt->bindParam(':nama', $nama);
            $stmt->bindParam(':nis', $nis);
            $stmt->bindParam(':kelas', $kelas);
            $stmt->bindParam(':jurusan', $jurusan);
            $stmt->bindParam(':jenis_kelamin', $jenisKelamin);
            $stmt->bindParam(':tempat_lahir', $tempat_lahir);
            $stmt->bindParam(':tanggal_lahir', $tanggal_lahir);
            $stmt->bindParam(':alamat', $alamat);
            $stmt->bindParam(':email', $email);
            $stmt->bindParam(':username', $username);
            $stmt->bindParam(':no_telp', $no_telp);
            $stmt->bindParam(':status', $status);
            $stmt->bindParam(':id_ortuWali', $id_ortuWali);
            $stmt->execute();

            $this->db->commit();
            return true;
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function deleteSiswa($id)
    {
        $stmt = $this->db->prepare("UPDATE siswa SET deleted_at = NOW() WHERE id = :id");
        $stmt->bindParam(':id', $id);
        return $stmt->execute();
    }

    public function getMaxNIS()
    {
        $stmt = $this->db->prepare("SELECT MAX(CAST(nis AS UNSIGNED)) as max_nis FROM siswa WHERE deleted_at IS NULL");
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result['max_nis'] ?? 0;
    }
}
