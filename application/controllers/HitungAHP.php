<?php
defined('BASEPATH') OR exit('No direct script access allowed');
// Mencegah akses langsung ke file PHP ini dari URL. Ini adalah standar keamanan CodeIgniter.

class HitungAHP extends CI_Controller {

    public function __construct() {
        parent::__construct();
        // Memanggil constructor dari class induk (CI_Controller). Ini wajib.
        $this->load->model('Jawaban_model');
        $this->load->model('Kursus_model');
        $this->load->model('Soal_model');
        // Memuat (load) model-model yang akan digunakan untuk berinteraksi dengan database.
    }

    public function index() {
        $id_user = $this->session->userdata('id');
        // Mengambil ID pengguna dari data sesi.
        if (!$id_user) {
            redirect('auth/login');
        }
        // Jika ID pengguna tidak ada (belum login), arahkan kembali ke halaman login.

        $user = $this->db->get_where('users', ['id' => $id_user])->row();
        // Mengambil data pengguna dari tabel 'users' berdasarkan ID.
        $data['jawaban'] = $this->Jawaban_model->get_jawaban_detail_by_user($id_user);
        // Mengambil jawaban kuesioner pengguna secara detail.
        $jawaban_nilai = $this->Jawaban_model->get_jawaban_by_user($id_user);
        // Mengambil jawaban kuesioner dalam format sederhana (id_soal => nilai).

        if (empty($jawaban_nilai)) {
            $this->session->set_flashdata('error', 'Anda belum mengisi kuesioner.');
            redirect('kuesioner');
        }
        // Jika tidak ada jawaban, tampilkan pesan error dan arahkan ke halaman kuesioner.

        // Hitung skor AHP berdasarkan jawaban
        $hasil_ahp = $this->hitung_ahp($jawaban_nilai);
        // Memanggil metode 'hitung_ahp' untuk melakukan perhitungan AHP.

        $kursus = $this->Kursus_model->get_all_kursus();
        // Mengambil semua data kursus dari database.
        $rekomendasi = [];
        // Membuat array kosong untuk menampung hasil rekomendasi.
        foreach ($kursus as $k) {
            $skor = isset($hasil_ahp[$k->id_kursus]) ? $hasil_ahp[$k->id_kursus] : 0;
            // Mengambil skor AHP untuk setiap kursus. Jika tidak ada, skornya 0.
            $rekomendasi[] = [
                'nama_kursus' => $k->nama_kursus,
                'deskripsi' => $k->deskripsi,
                'tujuan' => $k->tujuan,
                'skor' => $skor
            ];
        }
        // Menggabungkan data kursus dan skor AHP ke dalam satu array.

        usort($rekomendasi, function($a, $b) {
            return $b['skor'] <=> $a['skor'];
        });
        // Mengurutkan array rekomendasi berdasarkan skor secara menurun (dari terbesar ke terkecil).

        $data['rekomendasi'] = $rekomendasi;
        $data['user_name'] = $user->nama;
        // Menyiapkan data rekomendasi dan nama pengguna untuk dikirim ke view.

        $this->load->view('template-mahasiswa/header', ['title' => 'Hasil Rekomendasi']);
        $this->load->view('template-mahasiswa/sidebar');
        $this->load->view('hasil', $data);
        $this->load->view('template-mahasiswa/footer');
        // Memuat file-file view untuk menampilkan halaman hasil.
    }

    private function hitung_ahp($jawaban) {
        $map_soal_kursus = $this->Soal_model->get_mapping_soal_to_kursus();
        // Mengambil pemetaan soal ke kursus.
        $kursus_ids = array_unique(array_values($map_soal_kursus));
        // Mendapatkan daftar unik ID kursus yang relevan dari pemetaan.
        
        // Inisialisasi matriks
        // Menggunakan ID kursus sebagai kunci untuk menghindari "Undefined offset"
        $matrix = [];
        // Membuat matriks kosong.
        foreach ($kursus_ids as $i) {
            foreach ($kursus_ids as $j) {
                $matrix[$i][$j] = 1;
            }
        }
        // Mengisi matriks dengan nilai 1. Ini adalah matriks awal.

        // Mengisi diagonal matriks dengan bobot dari jawaban
        foreach ($jawaban as $id_soal => $nilai) {
            if (isset($map_soal_kursus[$id_soal])) {
                $id_kursus = $map_soal_kursus[$id_soal];
                $matrix[$id_kursus][$id_kursus] = $nilai;
            }
        }
        // Mengisi elemen diagonal matriks (misalnya matrix[A][A]) dengan nilai jawaban kuesioner.

        // Mengisi matriks dengan perbandingan berpasangan
        foreach ($kursus_ids as $i) {
            foreach ($kursus_ids as $j) {
                // Hindari pembagian nol dan pastikan diagonal tetap 1
                if ($i != $j && $matrix[$j][$j] != 0) {
                     $matrix[$i][$j] = $matrix[$i][$i] / $matrix[$j][$j];
                }
            }
        }
        // Mengisi elemen matriks lainnya dengan rasio bobot. Ini adalah inti simulasi perbandingan AHP.
        
        // Normalisasi matriks
        $normalized_matrix = $this->normalize_matrix($matrix);
        // Memanggil fungsi 'normalize_matrix' untuk menormalisasi matriks perbandingan.

        // Menghitung vektor eigen (bobot) dari matriks normal
        $eigenvector = $this->calculate_eigenvector($normalized_matrix);
        // Memanggil fungsi 'calculate_eigenvector' untuk mendapatkan bobot akhir.

        // Mengembalikan hasil dalam format id_kursus => skor
        $hasil_ahp = [];
        foreach ($kursus_ids as $id_kursus) {
            // Mengambil skor dari eigenvector menggunakan ID kursus
            $hasil_ahp[$id_kursus] = isset($eigenvector[$id_kursus]) ? $eigenvector[$id_kursus] : 0;
        }
        // Memformat hasil akhir menjadi array yang mudah digunakan.

        return $hasil_ahp;
    }

    /**
     * Normalisasi matriks (kolom)
     */
    private function normalize_matrix($matrix) {
        if (empty($matrix)) return [];
        $kursus_ids = array_keys($matrix);
        $normalized_matrix = [];
        
        // Hitung total setiap kolom
        $col_sums = [];
        foreach ($kursus_ids as $j) {
            $col_sums[$j] = 0;
            foreach ($kursus_ids as $i) {
                $col_sums[$j] += $matrix[$i][$j];
            }
        }
        // Menghitung jumlah total dari setiap kolom.

        // Normalisasi
        foreach ($kursus_ids as $i) {
            $normalized_matrix[$i] = [];
            foreach ($kursus_ids as $j) {
                if ($col_sums[$j] > 0) {
                    $normalized_matrix[$i][$j] = $matrix[$i][$j] / $col_sums[$j];
                } else {
                    $normalized_matrix[$i][$j] = 0;
                }
            }
        }
        // Membagi setiap elemen matriks dengan jumlah kolomnya.
        return $normalized_matrix;
    }

    /**
     * Menghitung vektor prioritas (eigenvector) sebagai rata-rata baris
     */
    private function calculate_eigenvector($normalized_matrix) {
        if (empty($normalized_matrix)) return [];
        $kursus_ids = array_keys($normalized_matrix);
        $eigenvector = [];
        $count = count($kursus_ids);
        
        foreach ($kursus_ids as $id) {
            $row_sum = array_sum($normalized_matrix[$id]);
            // Hindari pembagian nol
            $eigenvector[$id] = ($count > 0) ? $row_sum / $count : 0;
        }
        // Menghitung rata-rata dari setiap baris untuk mendapatkan bobot.
        
        return $eigenvector;
    }
}