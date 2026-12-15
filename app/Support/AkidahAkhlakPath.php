<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Peta jenjang materi Akidah Akhlak MA kelas 10–12 hasil analisis buku teks (Desember 2026).
 *
 * Kunci bab ditulis "kelas-bab" (mis. "11-2"). Data ini hanya dipakai untuk mengisi awal
 * elemen, pendekatan pembelajaran, dan prasyarat bab; guru dapat mengubahnya dari Web Guru.
 */
final class AkidahAkhlakPath
{
    public const SUBJECT_CODE = 'AKA';

    public const ELEMENTS = [
        'Akidah' => ['10-1', '10-6', '11-1', '11-2', '12-1', '12-6'],
        'Akhlak terpuji' => ['10-2', '11-5', '11-6', '12-2', '12-7'],
        'Akhlak tercela' => ['10-3', '10-7', '11-3', '11-7', '12-3', '12-8'],
        'Adab' => ['10-4', '11-4', '12-4', '12-9'],
        'Kisah keteladanan' => ['10-5', '10-8', '11-8', '12-5', '12-10'],
    ];

    /** Pendekatan per jenis materi: [pendekatan inti, contoh kegiatan, bukti belajar, daftar bab]. */
    public const APPROACHES = [
        'konsep' => [
            'Instruksi eksplisit dan tadabbur',
            'Guru menjelaskan konsep serta dalil naqli dan aqli. Siswa membuat peta konsep, mengamati fenomena alam atau kehidupan yang menunjukkan sifat atau nama Allah, lalu mengerjakan kuis singkat berulang untuk istilah dan makna.',
            'Peta konsep, kuis berjenjang, jurnal tadabbur',
            ['10-1', '10-6', '11-6', '12-1', '12-6'],
        ],
        'kalam' => [
            'Inkuiri sejarah dan diskusi terstruktur',
            'Siswa menyusun tabel perbandingan aliran per isu (pelaku dosa besar, takdir, sifat Allah, akal dan wahyu) lewat kerja kelompok jigsaw. Diskusi dimoderasi dengan bingkai tawasuth, bukan debat menang-kalah.',
            'Tabel perbandingan aliran, ringkasan sikap moderat',
            ['11-1', '11-2'],
        ],
        'terpuji' => [
            'Klarifikasi nilai dan pembiasaan',
            'Studi kasus dilema sehari-hari, proyek kecil seperti aksi kolaboratif di sekolah, dan target perilaku mingguan yang dipantau lewat jurnal.',
            'Analisis kasus, laporan aksi, jurnal muhasabah',
            ['10-2', '12-2', '12-7'],
        ],
        'tercela' => [
            'Analisis sebab-akibat dengan kerangka takhalli, tahalli, tajalli',
            'Siswa membuat pohon masalah dari akar penyakit hati ke perbuatan dan dampaknya, memakai berita aktual (korupsi, hoaks) sebagai kasus, dan berlatih cek fakta untuk bab hoaks dan fitnah. Topik sensitif dibahas berbasis dalil, tegas tetapi tidak merendahkan orang.',
            'Pohon masalah, rencana menghindari diri, poster kampanye',
            ['10-3', '10-7', '11-3', '11-7', '12-3', '12-8'],
        ],
        'adab' => [
            'Pemodelan, simulasi, dan pembiasaan',
            'Guru mencontohkan, lalu siswa bermain peran (bertamu, menemui tamu, rapat organisasi). Daftar periksa adab diisi siswa, teman, dan orang tua selama beberapa pekan.',
            'Lembar observasi, penilaian diri dan teman, umpan balik orang tua',
            ['10-4', '11-4', '12-4', '12-9'],
        ],
        'kisah' => [
            'Naratif dan analisis tokoh',
            'Bercerita atau menonton video kisah, lalu menggali ibrah dan relevansinya sekarang. Untuk ulama Nusantara, siswa dapat membuat profil tokoh lokal atau mewawancarai ulama setempat.',
            'Peta tokoh, esai ibrah, produk proyek',
            ['10-5', '10-8', '11-5', '11-8', '12-5', '12-10'],
        ],
    ];

    /** [bab, bab prasyarat, kekuatan (wajib|lunak), alasan]. */
    public const PREREQUISITES = [
        ['10-6', '10-1', 'wajib', 'Asmaul Husna adalah perluasan sifat-sifat Allah.'],
        ['11-1', '10-1', 'wajib', 'Ilmu kalam membahas sifat Allah, takdir, serta akal dan wahyu; buku langsung memakai istilah sifat wajib.'],
        ['11-2', '10-1', 'wajib', 'Perbedaan aliran kalam berpusat pada sifat Allah dan takdir.'],
        ['11-2', '11-1', 'wajib', 'Sejarah munculnya ilmu kalam menjadi latar lahirnya aliran-aliran.'],
        ['12-1', '10-1', 'wajib', 'Asmaul Husna adalah perluasan sifat-sifat Allah.'],
        ['12-1', '10-6', 'lunak', 'Pola belajarnya sama: pengertian, dalil, lalu meneladani.'],
        ['12-5', '11-5', 'wajib', 'Bab ini membahas kisah kesufian; konsep zuhud, wara\', dan takhalli-tahalli-tajalli dari bab tasawuf diperlukan.'],
        ['12-5', '11-6', 'wajib', 'Tingkatan syariat, tarekat, hakikat, makrifat membantu memahami laku spiritual para imam.'],
        ['12-10', '11-5', 'wajib', 'Bab ini membahas kisah kesufian ulama Nusantara; konsep tasawuf diperlukan.'],
        ['12-10', '11-6', 'wajib', 'Tingkatan spiritual membantu memahami laku para ulama.'],
        ['11-3', '10-3', 'lunak', 'Penyakit hati (hubbuddunya, syahwat) adalah akar banyak dosa besar.'],
        ['11-3', '10-4', 'lunak', 'Durhaka adalah lawan dari adab kepada orang tua.'],
        ['11-7', '10-7', 'lunak', 'Sifat tamak adalah akar bakhil dan korupsi.'],
        ['11-7', '11-5', 'lunak', 'Takhalli, tahalli, tajalli memberi kerangka cara menghindari akhlak tercela.'],
        ['12-3', '10-3', 'lunak', 'Hasad dan sombong sering menjadi akar fitnah.'],
        ['12-8', '10-3', 'lunak', 'Hasad sering menjadi akar namimah dan gibah.'],
        ['12-8', '11-5', 'lunak', 'Takhalli, tahalli, tajalli memberi kerangka cara menghindari akhlak tercela.'],
        ['12-2', '10-2', 'lunak', 'Tawasuth adalah wujud hikmah; musawah adalah wujud \'adalah dalam kehidupan sosial.'],
        ['12-2', '11-2', 'lunak', 'Sikap moderat lahir dari cara Ahlusunah menengahi aliran yang ekstrem.'],
        ['12-9', '12-4', 'lunak', 'Etika kerja adalah adab bergaul dalam struktur formal.'],
        ['12-9', '11-4', 'lunak', 'Adab di ruang publik menjadi dasar etika berorganisasi.'],
    ];

    public static function element(string $key): ?string
    {
        foreach (self::ELEMENTS as $name => $keys) if (in_array($key, $keys, true)) return $name;
        return null;
    }

    /** @return array{0:string,1:string,2:string}|null */
    public static function approach(string $key): ?array
    {
        foreach (self::APPROACHES as $row) if (in_array($key, $row[3], true)) return [$row[0], $row[1], $row[2]];
        return null;
    }

    /** Semua kunci bab, mis. ['10-1', ..., '12-10']. */
    public static function keys(): array
    {
        return array_merge(...array_values(self::ELEMENTS));
    }

    /** Mengisi elemen, pendekatan, dan prasyarat bab Akidah Akhlak yang sudah ada. Aman diulang. */
    public static function apply(): void
    {
        $subject = DB::table('subjects')->where('code', self::SUBJECT_CODE)->value('id');
        $ids = [];
        foreach (self::keys() as $key) {
            [$grade, $chapter] = array_map('intval', explode('-', $key));
            $ids[$key] = DB::table('materials')->join('modules', 'modules.id', '=', 'materials.module_id')
                ->whereNull('materials.deleted_at')->where('modules.grade', $grade)->where('materials.chapter', $chapter)
                ->when($subject, fn ($q) => $q->where(fn ($q) => $q->where('modules.subject_id', $subject)->orWhereNull('modules.subject_id')))
                ->orderBy('materials.created_at')->value('materials.id');
        }

        foreach ($ids as $key => $id) {
            if (!$id) continue;
            $approach = self::approach($key);
            $row = DB::table('materials')->where('id', $id)->first(['element', 'approach']);
            $update = [];
            if (!$row->element) $update['element'] = self::element($key);
            if (!$row->approach && $approach) $update += ['approach' => $approach[0],
                'approach_activities' => $approach[1], 'approach_evidence' => $approach[2]];
            if ($update) DB::table('materials')->where('id', $id)->update($update);
        }

        // Bab yang prasyaratnya sudah pernah diatur (oleh seed sebelumnya atau guru) tidak diubah.
        $configured = DB::table('material_prerequisites')->distinct()->pluck('material_id')->flip();
        $now = now();
        foreach (self::PREREQUISITES as [$key, $before, $strength, $reason]) {
            if (empty($ids[$key]) || empty($ids[$before]) || isset($configured[$ids[$key]])) continue;
            DB::table('material_prerequisites')->insertOrIgnore([
                'id' => (string) Str::uuid(), 'material_id' => $ids[$key], 'prerequisite_id' => $ids[$before],
                'strength' => $strength, 'reason' => $reason, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }
}
