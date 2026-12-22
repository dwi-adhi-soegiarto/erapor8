<?php

namespace Tests\Unit;

use App\Services\LegerAkhirService;
use PHPUnit\Framework\TestCase;

class LegerAkhirServiceTest extends TestCase
{
    public function test_aggregates_multi_semester_scores_excluding_pkl_semester_and_rounds_to_two_decimals(): void
    {
        $service = new LegerAkhirService();

        $semesters = [
            ['semester_id' => '20231', 'label' => 'Sem 1', 'nama' => '2023/2024 Ganjil'],
            ['semester_id' => '20232', 'label' => 'Sem 2', 'nama' => '2023/2024 Genap'],
            ['semester_id' => '20241', 'label' => 'Sem 3', 'nama' => '2024/2025 Ganjil'],
            ['semester_id' => '20242', 'label' => 'Sem 4', 'nama' => '2024/2025 Genap'],
            ['semester_id' => '20251', 'label' => 'Sem 5', 'nama' => '2025/2026 Ganjil'],
            ['semester_id' => '20252', 'label' => 'Sem 6', 'nama' => '2025/2026 Genap (PKL)'],
        ];

        $mapelList = [
            ['mata_pelajaran_id' => 'MTK', 'nama_mata_pelajaran' => 'Matematika', 'kelompok_id' => 1, 'no_urut' => 1],
            ['mata_pelajaran_id' => 'BIN', 'nama_mata_pelajaran' => 'Bahasa Indonesia', 'kelompok_id' => 1, 'no_urut' => 2],
        ];

        $students = [
            [
                'peserta_didik_id' => 'pd-1',
                'nama' => 'ANDI',
                'nisn' => '001',
                'semester_ids' => ['20231', '20232', '20241', '20242', '20251', '20252'],
                // Sem 6 (20252) is PKL -> no regular subject score
                'scores' => [
                    'MTK' => ['20231' => 80, '20232' => 85, '20241' => 90, '20242' => 82, '20251' => 84],
                    'BIN' => ['20231' => 88, '20232' => 89, '20241' => 90, '20242' => 91, '20251' => 92],
                ],
                'nilai_pkl' => 95.5,
                'nilai_ukk' => 92.0,
            ],
        ];

        $result = $service->aggregateLeggerData($students, $semesters, $mapelList);

        $this->assertCount(1, $result['siswa_list']);
        $andi = $result['siswa_list'][0];

        // MTK: (80+85+90+82+84)/5 = 421/5 = 84.2
        $this->assertSame(84.2, $andi['nilai_per_mapel']['MTK']['rata_rata']);
        $this->assertNull($andi['nilai_per_mapel']['MTK']['per_semester']['20252']);

        // BIN: (88+89+90+91+92)/5 = 90.0
        $this->assertSame(90.0, $andi['nilai_per_mapel']['BIN']['rata_rata']);

        // PKL & UKK stored separately, rata_rata_total excludes PKL & UKK: (84.2 + 90.0) / 2 = 87.1
        $this->assertSame(95.5, $andi['nilai_pkl']);
        $this->assertSame(92.0, $andi['nilai_ukk']);
        $this->assertSame(87.1, $andi['rata_rata_total']);
        $this->assertFalse($andi['is_incomplete']);
    }

    public function test_flags_transfer_student_with_fewer_semesters_as_incomplete(): void
    {
        $service = new LegerAkhirService();

        $semesters = [
            ['semester_id' => '20231', 'label' => 'Sem 1', 'nama' => '2023/2024 Ganjil'],
            ['semester_id' => '20232', 'label' => 'Sem 2', 'nama' => '2023/2024 Genap'],
            ['semester_id' => '20241', 'label' => 'Sem 3', 'nama' => '2024/2025 Ganjil'],
        ];

        $mapelList = [
            ['mata_pelajaran_id' => 'MTK', 'nama_mata_pelajaran' => 'Matematika', 'kelompok_id' => 1, 'no_urut' => 1],
        ];

        $students = [
            [
                'peserta_didik_id' => 'pd-reguler',
                'nama' => 'BUDI',
                'nisn' => '001',
                'semester_ids' => ['20231', '20232', '20241'],
                'scores' => ['MTK' => ['20231' => 80, '20232' => 81, '20241' => 82]],
                'nilai_pkl' => null,
                'nilai_ukk' => null,
            ],
            [
                'peserta_didik_id' => 'pd-pindahan',
                'nama' => 'CITRA',
                'nisn' => '002',
                'semester_ids' => ['20241'],
                'scores' => ['MTK' => ['20241' => 86]],
                'nilai_pkl' => null,
                'nilai_ukk' => null,
            ],
        ];

        $result = $service->aggregateLeggerData($students, $semesters, $mapelList);

        $this->assertSame(3, $result['max_semester_count']);
        $this->assertFalse($result['siswa_list'][0]['is_incomplete']);
        $this->assertTrue($result['siswa_list'][1]['is_incomplete']);
        $this->assertSame(1, $result['siswa_list'][1]['semester_count']);
        $this->assertSame(86.0, $result['siswa_list'][1]['nilai_per_mapel']['MTK']['rata_rata']);
    }

    public function test_rounds_repeating_decimals_to_two_decimal_places(): void
    {
        $service = new LegerAkhirService();

        $semesters = [
            ['semester_id' => '20231', 'label' => 'Sem 1', 'nama' => 'Sem 1'],
            ['semester_id' => '20232', 'label' => 'Sem 2', 'nama' => 'Sem 2'],
            ['semester_id' => '20241', 'label' => 'Sem 3', 'nama' => 'Sem 3'],
        ];

        $mapelList = [
            ['mata_pelajaran_id' => 'MTK', 'nama_mata_pelajaran' => 'Matematika', 'kelompok_id' => 1, 'no_urut' => 1],
        ];

        $students = [
            [
                'peserta_didik_id' => 'pd-1',
                'nama' => 'DEWI',
                'nisn' => '003',
                'semester_ids' => ['20231', '20232', '20241'],
                // (80 + 81 + 85) / 3 = 246 / 3 = 82.0; let's use 80, 81, 84 => 245/3 = 81.6666... => 81.67
                'scores' => ['MTK' => ['20231' => 80, '20232' => 81, '20241' => 84]],
                'nilai_pkl' => null,
                'nilai_ukk' => null,
            ],
        ];

        $result = $service->aggregateLeggerData($students, $semesters, $mapelList);

        $this->assertSame(81.67, $result['siswa_list'][0]['nilai_per_mapel']['MTK']['rata_rata']);
        $this->assertSame(81.67, $result['siswa_list'][0]['rata_rata_total']);
    }

    public function test_detects_semester_genap_from_semester_id(): void
    {
        $service = new LegerAkhirService();

        $this->assertTrue($service->isSemesterGenap('20252'));
        $this->assertTrue($service->isSemesterGenap('20262'));
        $this->assertFalse($service->isSemesterGenap('20251'));
        $this->assertFalse($service->isSemesterGenap('20261'));
        $this->assertFalse($service->isSemesterGenap(''));
    }

    public function test_separates_mapel_pilihan_sharing_parent_id_and_merges_same_named_pilihan(): void
    {
        $service = new LegerAkhirService();

        $entries = [
            [
                'peserta_didik_id' => 'pd-1',
                'semester_id' => '20231',
                'mata_pelajaran_id' => 'INF',
                'nama_mata_pelajaran' => 'Informatika',
                'kelompok_id' => 1,
                'no_urut' => 5,
                'jenis_rombel' => 1,
                'kompetensi_id' => 4,
                'nilai' => 80,
            ],
            [
                'peserta_didik_id' => 'pd-1',
                'semester_id' => '20232',
                'mata_pelajaran_id' => 'INF',
                'nama_mata_pelajaran' => 'Informatika',
                'kelompok_id' => 1,
                'no_urut' => 5,
                'jenis_rombel' => 1,
                'kompetensi_id' => 4,
                'nilai' => 85,
            ],
            // Sem 3: Mapel Pilihan "Aplikasi Pengolah Angka" memakai mata_pelajaran_id induk INF
            [
                'peserta_didik_id' => 'pd-1',
                'semester_id' => '20241',
                'mata_pelajaran_id' => 'INF',
                'nama_mata_pelajaran' => 'Aplikasi Pengolah Angka',
                'kelompok_id' => 2,
                'no_urut' => 9,
                'jenis_rombel' => 16,
                'kompetensi_id' => 4,
                'nilai' => 60,
            ],
            // Sem 4: Mapel Pilihan "Aplikasi Pengolah Angka" memakai mata_pelajaran_id berbeda (APA)
            [
                'peserta_didik_id' => 'pd-1',
                'semester_id' => '20242',
                'mata_pelajaran_id' => 'APA',
                'nama_mata_pelajaran' => 'Aplikasi  Pengolah Angka',
                'kelompok_id' => 2,
                'no_urut' => 9,
                'jenis_rombel' => 16,
                'kompetensi_id' => 4,
                'nilai' => 72,
            ],
        ];

        $collected = $service->collectMapelAndScores($entries);

        $this->assertCount(2, $collected['mapel_list']);
        $this->assertCount(1, $collected['shared_mapel_warnings']);
        $this->assertSame('INF', $collected['shared_mapel_warnings'][0]['mata_pelajaran_id']);

        $inf = collect($collected['mapel_list'])->firstWhere('nama_mata_pelajaran', 'Informatika');
        $apa = collect($collected['mapel_list'])->firstWhere('nama_mata_pelajaran', 'Aplikasi Pengolah Angka');
        $this->assertNotNull($inf);
        $this->assertNotNull($apa);
        $this->assertNotSame($inf['mata_pelajaran_id'], $apa['mata_pelajaran_id']);

        $semesters = [
            ['semester_id' => '20231', 'label' => 'Sem 1', 'nama' => 'Sem 1'],
            ['semester_id' => '20232', 'label' => 'Sem 2', 'nama' => 'Sem 2'],
            ['semester_id' => '20241', 'label' => 'Sem 3', 'nama' => 'Sem 3'],
            ['semester_id' => '20242', 'label' => 'Sem 4', 'nama' => 'Sem 4'],
        ];

        $students = [
            [
                'peserta_didik_id' => 'pd-1',
                'nama' => 'SISWA 1',
                'nisn' => '001',
                'semester_ids' => ['20231', '20232', '20241', '20242'],
                'scores' => $service->resolveRawScores($collected['raw_scores']['pd-1'] ?? []),
                'nilai_pkl' => null,
                'nilai_ukk' => null,
            ],
        ];

        $aggregated = $service->aggregateLeggerData($students, $semesters, $collected['mapel_list']);
        $siswa = $aggregated['siswa_list'][0];

        // Informatika hanya Sem 1 (80) & Sem 2 (85) => rata-rata 82.5, Sem 3 null
        $this->assertSame(82.5, $siswa['nilai_per_mapel'][$inf['mata_pelajaran_id']]['rata_rata']);
        $this->assertNull($siswa['nilai_per_mapel'][$inf['mata_pelajaran_id']]['per_semester']['20241']);

        // Aplikasi Pengolah Angka tergabung Sem 3 (60) & Sem 4 (72) => rata-rata 66.0
        $this->assertSame(66.0, $siswa['nilai_per_mapel'][$apa['mata_pelajaran_id']]['rata_rata']);
        $this->assertSame(60.0, $siswa['nilai_per_mapel'][$apa['mata_pelajaran_id']]['per_semester']['20241']);
        $this->assertSame(72.0, $siswa['nilai_per_mapel'][$apa['mata_pelajaran_id']]['per_semester']['20242']);
    }

    public function test_merges_mapel_pilihan_with_minor_typo_but_keeps_numbered_variants_separate(): void
    {
        $service = new LegerAkhirService();

        $entries = [
            // Sem 3: Typo "Perkantotan"
            [
                'peserta_didik_id' => 'pd-1',
                'semester_id' => '20241',
                'mata_pelajaran_id' => 'INF',
                'nama_mata_pelajaran' => 'Program Aplikasi Perkantotan',
                'kelompok_id' => 2,
                'no_urut' => 9,
                'jenis_rombel' => 16,
                'kompetensi_id' => 4,
                'nilai' => 84,
            ],
            // Sem 4: Benar "Perkantoran"
            [
                'peserta_didik_id' => 'pd-1',
                'semester_id' => '20242',
                'mata_pelajaran_id' => 'INF',
                'nama_mata_pelajaran' => 'Program Aplikasi Perkantoran',
                'kelompok_id' => 2,
                'no_urut' => 9,
                'jenis_rombel' => 16,
                'kompetensi_id' => 4,
                'nilai' => 85,
            ],
            // Guard: Mapel bernomor berbeda tidak boleh digabung
            [
                'peserta_didik_id' => 'pd-1',
                'semester_id' => '20241',
                'mata_pelajaran_id' => 'MP1',
                'nama_mata_pelajaran' => 'Bahasa Jepang 1',
                'kelompok_id' => 2,
                'no_urut' => 10,
                'jenis_rombel' => 16,
                'kompetensi_id' => 4,
                'nilai' => 80,
            ],
            [
                'peserta_didik_id' => 'pd-1',
                'semester_id' => '20242',
                'mata_pelajaran_id' => 'MP1',
                'nama_mata_pelajaran' => 'Bahasa Jepang 2',
                'kelompok_id' => 2,
                'no_urut' => 10,
                'jenis_rombel' => 16,
                'kompetensi_id' => 4,
                'nilai' => 90,
            ],
        ];

        $collected = $service->collectMapelAndScores($entries);

        // 1 mapel untuk Program Aplikasi Perkantoran + 2 mapel untuk Bahasa Jepang 1 & 2 = 3 mapel
        $this->assertCount(3, $collected['mapel_list']);

        $perkantoran = collect($collected['mapel_list'])->firstWhere('nama_mata_pelajaran', 'Program Aplikasi Perkantoran');
        $this->assertNotNull($perkantoran);

        $semesters = [
            ['semester_id' => '20241', 'label' => 'Sem 3', 'nama' => 'Sem 3'],
            ['semester_id' => '20242', 'label' => 'Sem 4', 'nama' => 'Sem 4'],
        ];
        $students = [
            [
                'peserta_didik_id' => 'pd-1',
                'nama' => 'SISWA 1',
                'nisn' => '001',
                'semester_ids' => ['20241', '20242'],
                'scores' => $service->resolveRawScores($collected['raw_scores']['pd-1'] ?? []),
                'nilai_pkl' => null,
                'nilai_ukk' => null,
            ],
        ];

        $aggregated = $service->aggregateLeggerData($students, $semesters, $collected['mapel_list']);
        $siswa = $aggregated['siswa_list'][0];

        $this->assertSame(84.5, $siswa['nilai_per_mapel'][$perkantoran['mata_pelajaran_id']]['rata_rata']);
        $this->assertSame(84.0, $siswa['nilai_per_mapel'][$perkantoran['mata_pelajaran_id']]['per_semester']['20241']);
        $this->assertSame(85.0, $siswa['nilai_per_mapel'][$perkantoran['mata_pelajaran_id']]['per_semester']['20242']);
    }

    public function test_merges_mapel_pilihan_with_prefix_rename_across_semesters_but_guards_same_semester_and_different_cores(): void
    {
        $service = new LegerAkhirService();

        $entries = [
            // Sem 3: "Program Pengolah Angka"
            [
                'peserta_didik_id' => 'pd-1',
                'semester_id' => '20241',
                'mata_pelajaran_id' => 'INF',
                'nama_mata_pelajaran' => 'Program Pengolah Angka',
                'kelompok_id' => 2,
                'no_urut' => 9,
                'jenis_rombel' => 16,
                'kompetensi_id' => 4,
                'nilai' => 85,
            ],
            // Sem 4 & 5: Berganti nama menjadi "Aplikasi Pengolah Angka"
            [
                'peserta_didik_id' => 'pd-1',
                'semester_id' => '20242',
                'mata_pelajaran_id' => 'INF',
                'nama_mata_pelajaran' => 'Aplikasi Pengolah Angka',
                'kelompok_id' => 2,
                'no_urut' => 9,
                'jenis_rombel' => 16,
                'kompetensi_id' => 4,
                'nilai' => 97,
            ],
            [
                'peserta_didik_id' => 'pd-1',
                'semester_id' => '20251',
                'mata_pelajaran_id' => 'INF',
                'nama_mata_pelajaran' => 'Aplikasi Pengolah Angka',
                'kelompok_id' => 2,
                'no_urut' => 9,
                'jenis_rombel' => 16,
                'kompetensi_id' => 4,
                'nilai' => 76,
            ],
            // Guard: Inti mapel berbeda (Inggris vs Indonesia) tidak boleh digabung
            [
                'peserta_didik_id' => 'pd-1',
                'semester_id' => '20241',
                'mata_pelajaran_id' => 'BIG',
                'nama_mata_pelajaran' => 'Bahasa Inggris Lanjut',
                'kelompok_id' => 2,
                'no_urut' => 10,
                'jenis_rombel' => 16,
                'kompetensi_id' => 4,
                'nilai' => 80,
            ],
            [
                'peserta_didik_id' => 'pd-1',
                'semester_id' => '20242',
                'mata_pelajaran_id' => 'BIN',
                'nama_mata_pelajaran' => 'Bahasa Indonesia Lanjut',
                'kelompok_id' => 2,
                'no_urut' => 11,
                'jenis_rombel' => 16,
                'kompetensi_id' => 4,
                'nilai' => 90,
            ],
        ];

        $collected = $service->collectMapelAndScores($entries);

        // 1 mapel gabungan (Aplikasi Pengolah Angka) + 2 mapel Bahasa = 3 mapel
        $this->assertCount(3, $collected['mapel_list']);

        $apa = collect($collected['mapel_list'])->firstWhere('nama_mata_pelajaran', 'Aplikasi Pengolah Angka');
        $this->assertNotNull($apa);

        $semesters = [
            ['semester_id' => '20241', 'label' => 'Sem 3', 'nama' => 'Sem 3'],
            ['semester_id' => '20242', 'label' => 'Sem 4', 'nama' => 'Sem 4'],
            ['semester_id' => '20251', 'label' => 'Sem 5', 'nama' => 'Sem 5'],
        ];
        $students = [
            [
                'peserta_didik_id' => 'pd-1',
                'nama' => 'ADE FINA',
                'nisn' => '001',
                'semester_ids' => ['20241', '20242', '20251'],
                'scores' => $service->resolveRawScores($collected['raw_scores']['pd-1'] ?? []),
                'nilai_pkl' => null,
                'nilai_ukk' => null,
            ],
        ];

        $aggregated = $service->aggregateLeggerData($students, $semesters, $collected['mapel_list']);
        $siswa = $aggregated['siswa_list'][0];

        // (85 + 97 + 76) / 3 = 258 / 3 = 86.0
        $this->assertSame(86.0, $siswa['nilai_per_mapel'][$apa['mata_pelajaran_id']]['rata_rata']);
        $this->assertSame(85.0, $siswa['nilai_per_mapel'][$apa['mata_pelajaran_id']]['per_semester']['20241']);
        $this->assertSame(97.0, $siswa['nilai_per_mapel'][$apa['mata_pelajaran_id']]['per_semester']['20242']);
        $this->assertSame(76.0, $siswa['nilai_per_mapel'][$apa['mata_pelajaran_id']]['per_semester']['20251']);

        // Guard: Jika muncul di semester yang sama, jangan digabung
        $sameSemesterEntries = [
            [
                'peserta_didik_id' => 'pd-2',
                'semester_id' => '20241',
                'mata_pelajaran_id' => 'INF',
                'nama_mata_pelajaran' => 'Program Pengolah Angka',
                'kelompok_id' => 2,
                'no_urut' => 9,
                'jenis_rombel' => 16,
                'kompetensi_id' => 4,
                'nilai' => 80,
            ],
            [
                'peserta_didik_id' => 'pd-2',
                'semester_id' => '20241',
                'mata_pelajaran_id' => 'APA',
                'nama_mata_pelajaran' => 'Aplikasi Pengolah Angka',
                'kelompok_id' => 2,
                'no_urut' => 10,
                'jenis_rombel' => 16,
                'kompetensi_id' => 4,
                'nilai' => 85,
            ],
        ];
        $sameSemCollected = $service->collectMapelAndScores($sameSemesterEntries);
        $this->assertCount(2, $sameSemCollected['mapel_list']);
    }

    public function test_collect_mapel_uses_latest_semester_kelompok_and_no_urut(): void
    {
        $service = new LegerAkhirService();

        $entries = [
            [
                'peserta_didik_id' => 'pd-1',
                'semester_id' => '20231',
                'mata_pelajaran_id' => '300311900',
                'nama_mata_pelajaran' => 'Bahasa Jawa',
                'kelompok_id' => 16,
                'no_urut' => 7,
                'jenis_rombel' => 1,
                'kompetensi_id' => 4,
                'nilai' => 80,
            ],
            [
                'peserta_didik_id' => 'pd-1',
                'semester_id' => '20261',
                'mata_pelajaran_id' => '300311900',
                'nama_mata_pelajaran' => 'Bahasa Jawa',
                'kelompok_id' => 99,
                'no_urut' => 1,
                'jenis_rombel' => 1,
                'kompetensi_id' => 4,
                'nilai' => 85,
            ],
        ];

        $result = $service->collectMapelAndScores($entries);

        $this->assertCount(1, $result['mapel_list']);
        $this->assertSame(99, $result['mapel_list'][0]['kelompok_id']);
        $this->assertSame(1, $result['mapel_list'][0]['no_urut']);
    }
}
