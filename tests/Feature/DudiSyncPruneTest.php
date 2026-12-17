<?php

namespace Tests\Feature;

use App\Console\Commands\Dapodik;
use App\Models\AnggotaAktPd;
use App\Models\BimbingPd;
use App\Models\PesertaDidik;
use App\Models\Ptk;
use App\Models\Sekolah;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class DudiSyncPruneTest extends TestCase
{
    use DatabaseTransactions;

    private function makeDudiPayload(
        string $sekolahId,
        string $dudiId,
        string $mouId,
        string $aktPdId,
        array $anggotaList,
        array $bimbingList
    ): array {
        return [
            'dudi_id' => $dudiId,
            'sekolah_id' => $sekolahId,
            'nama' => 'DUDI Sync Prune Test',
            'bidang_usaha_id' => '1',
            'alamat_jalan' => 'Jl. Test',
            'rt' => '01',
            'rw' => '01',
            'nama_dusun' => 'Dusun',
            'desa_kelurahan' => 'Desa',
            'kode_wilayah' => '030000',
            'kode_pos' => '52353',
            'lintang' => null,
            'bujur' => null,
            'nomor_telepon' => '08123456789',
            'nomor_fax' => null,
            'email' => null,
            'website' => null,
            'npwp' => null,
            'mou' => [
                [
                    'mou_id' => $mouId,
                    'sekolah_id' => $sekolahId,
                    'id_jns_ks' => '1',
                    'dudi_id' => $dudiId,
                    'nomor_mou' => 'MOU-001',
                    'judul_mou' => 'MOU Test',
                    'tanggal_mulai' => '2026-07-01',
                    'tanggal_selesai' => '2027-06-30',
                    'nama_dudi' => 'DUDI Sync Prune Test',
                    'npwp_dudi' => null,
                    'nama_bidang_usaha' => 'Otomotif',
                    'telp_kantor' => '08123456789',
                    'fax' => null,
                    'contact_person' => 'Budi',
                    'telp_cp' => '08123456789',
                    'jabatan_cp' => 'HRD',
                    'akt_pd' => [
                        [
                            'id_akt_pd' => $aktPdId,
                            'id_jns_akt_pd' => '7',
                            'judul_akt_pd' => 'PKL_TSM',
                            'sk_tugas' => 'SK-01',
                            'tgl_sk_tugas' => '2026-07-01',
                            'ket_akt' => null,
                            'a_komunal' => '0',
                            'anggota_akt_pd' => $anggotaList,
                            'bimbing_pd' => $bimbingList,
                        ],
                    ],
                ],
            ],
        ];
    }

    private function createFixtureEntities(): array
    {
        $sekolah = Sekolah::first();
        $this->assertNotNull($sekolah, 'Harus ada sekolah di database untuk fixture test');
        $sekolahId = $sekolah->sekolah_id;

        $pd1 = PesertaDidik::create([
            'peserta_didik_id' => (string) Str::uuid(),
            'peserta_didik_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'nama' => 'Siswa Tetap Sync',
            'no_induk' => '9901',
            'nisn' => '0099010001',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Pemalang',
            'tanggal_lahir' => '2009-01-01',
            'agama_id' => 1,
            'status' => 'Anak Kandung',
            'anak_ke' => 1,
            'kode_wilayah' => '030000',
            'email' => 's1@example.test',
            'nama_ibu' => 'Ibu 1',
            'nama_ayah' => 'Ayah 1',
            'kerja_ibu' => 1,
            'kerja_ayah' => 1,
            'active' => 1,
            'last_sync' => now(),
        ]);

        $pd2 = PesertaDidik::create([
            'peserta_didik_id' => (string) Str::uuid(),
            'peserta_didik_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'nama' => 'Siswa Pindah Sync',
            'no_induk' => '9902',
            'nisn' => '0099010002',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Pemalang',
            'tanggal_lahir' => '2009-02-02',
            'agama_id' => 1,
            'status' => 'Anak Kandung',
            'anak_ke' => 1,
            'kode_wilayah' => '030000',
            'email' => 's2@example.test',
            'nama_ibu' => 'Ibu 2',
            'nama_ayah' => 'Ayah 2',
            'kerja_ibu' => 1,
            'kerja_ayah' => 1,
            'active' => 1,
            'last_sync' => now(),
        ]);

        $guru1 = Ptk::create([
            'guru_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'nama' => 'Guru Tetap Sync',
            'nuptk' => '7777777777777701',
            'nip' => '198001012010011001',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Pemalang',
            'tanggal_lahir' => '1980-01-01',
            'agama_id' => 1,
            'kode_wilayah' => '030000',
            'email' => 'g1@example.test',
            'jenis_ptk_id' => 4,
            'status_kepegawaian_id' => 1,
            'last_sync' => now(),
        ]);

        $guru2 = Ptk::create([
            'guru_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'nama' => 'Guru Dihapus Sync',
            'nuptk' => '7777777777777702',
            'nip' => '198001012010011002',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Pemalang',
            'tanggal_lahir' => '1980-02-02',
            'agama_id' => 1,
            'kode_wilayah' => '030000',
            'email' => 'g2@example.test',
            'jenis_ptk_id' => 4,
            'status_kepegawaian_id' => 1,
            'last_sync' => now(),
        ]);

        return compact('sekolahId', 'pd1', 'pd2', 'guru1', 'guru2');
    }

    public function test_simpan_dudi_prunes_removed_anggota_and_bimbing_and_restores_readded(): void
    {
        $f = $this->createFixtureEntities();
        request()->merge(['sekolah_id' => $f['sekolahId']]);

        $dudiId = (string) Str::uuid();
        $mouId = (string) Str::uuid();
        $aktPdId = (string) Str::uuid();
        $ang1 = (string) Str::uuid();
        $ang2 = (string) Str::uuid();
        $bimb1 = (string) Str::uuid();
        $bimb2 = (string) Str::uuid();

        $initial = $this->makeDudiPayload(
            $f['sekolahId'],
            $dudiId,
            $mouId,
            $aktPdId,
            [
                [
                    'id_ang_akt_pd' => $ang1,
                    'nm_pd' => $f['pd1']->nama,
                    'nipd' => $f['pd1']->no_induk,
                    'jns_peran_pd' => '3',
                    'registrasi_peserta_didik' => ['peserta_didik_id' => $f['pd1']->peserta_didik_id],
                ],
                [
                    'id_ang_akt_pd' => $ang2,
                    'nm_pd' => $f['pd2']->nama,
                    'nipd' => $f['pd2']->no_induk,
                    'jns_peran_pd' => '3',
                    'registrasi_peserta_didik' => ['peserta_didik_id' => $f['pd2']->peserta_didik_id],
                ],
            ],
            [
                [
                    'id_bimb_pd' => $bimb1,
                    'ptk_id' => $f['guru1']->guru_id,
                    'urutan_pembimbing' => 1,
                ],
                [
                    'id_bimb_pd' => $bimb2,
                    'ptk_id' => $f['guru2']->guru_id,
                    'urutan_pembimbing' => 2,
                ],
            ]
        );

        simpan_dudi($initial);

        $this->assertNotNull(AnggotaAktPd::find($ang1));
        $this->assertNotNull(AnggotaAktPd::find($ang2));
        $this->assertNotNull(BimbingPd::find($bimb1));
        $this->assertNotNull(BimbingPd::find($bimb2));

        // Second sync: pd2 and guru2 removed in Dapodik
        $updated = $this->makeDudiPayload(
            $f['sekolahId'],
            $dudiId,
            $mouId,
            $aktPdId,
            [
                [
                    'id_ang_akt_pd' => $ang1,
                    'nm_pd' => $f['pd1']->nama,
                    'nipd' => $f['pd1']->no_induk,
                    'jns_peran_pd' => '3',
                    'registrasi_peserta_didik' => ['peserta_didik_id' => $f['pd1']->peserta_didik_id],
                ],
            ],
            [
                [
                    'id_bimb_pd' => $bimb1,
                    'ptk_id' => $f['guru1']->guru_id,
                    'urutan_pembimbing' => 1,
                ],
            ]
        );

        simpan_dudi($updated);

        $this->assertNotNull(AnggotaAktPd::find($ang1));
        $this->assertNull(AnggotaAktPd::find($ang2), 'Removed anggota_akt_pd must be soft-deleted');
        $this->assertSoftDeleted('anggota_akt_pd', ['anggota_akt_pd_id' => $ang2]);

        $this->assertNotNull(BimbingPd::find($bimb1));
        $this->assertNull(BimbingPd::find($bimb2), 'Removed bimbing_pd must be soft-deleted');
        $this->assertSoftDeleted('bimbing_pd', ['bimbing_pd_id' => $bimb2]);

        // Third sync: all anggota removed (empty array -> stdClass via array_to_object)
        $emptyAnggota = $this->makeDudiPayload(
            $f['sekolahId'],
            $dudiId,
            $mouId,
            $aktPdId,
            [],
            [
                [
                    'id_bimb_pd' => $bimb1,
                    'ptk_id' => $f['guru1']->guru_id,
                    'urutan_pembimbing' => 1,
                ],
            ]
        );

        simpan_dudi($emptyAnggota);

        $this->assertNull(AnggotaAktPd::find($ang1), 'Last remaining anggota_akt_pd must also be soft-deleted when empty');

        // Fourth sync: pd1 re-added -> restored
        simpan_dudi($updated);
        $this->assertNotNull(AnggotaAktPd::find($ang1), 'Re-added anggota_akt_pd must be restored');
    }

    public function test_simpan_dudi_prunes_removed_mou_and_akt_pd(): void
    {
        $f = $this->createFixtureEntities();
        request()->merge(['sekolah_id' => $f['sekolahId']]);

        $dudiId = (string) Str::uuid();
        $mou1 = (string) Str::uuid();
        $mou2 = (string) Str::uuid();
        $akt1 = (string) Str::uuid();
        $akt2 = (string) Str::uuid();

        $payload = $this->makeDudiPayload($f['sekolahId'], $dudiId, $mou1, $akt1, [], []);
        $payload['mou'][] = array_merge($payload['mou'][0], [
            'mou_id' => $mou2,
            'nomor_mou' => 'MOU-002',
            'akt_pd' => [
                [
                    'id_akt_pd' => $akt2,
                    'id_jns_akt_pd' => '7',
                    'judul_akt_pd' => 'PKL_TSM_2',
                    'sk_tugas' => 'SK-02',
                    'tgl_sk_tugas' => '2026-07-01',
                    'ket_akt' => null,
                    'a_komunal' => '0',
                    'anggota_akt_pd' => [],
                    'bimbing_pd' => [],
                ],
            ],
        ]);
        $payload['mou'][0]['akt_pd'][] = [
            'id_akt_pd' => $akt2 . '_sub',
            'id_jns_akt_pd' => '7',
            'judul_akt_pd' => 'PKL_TSM_SUB',
            'sk_tugas' => 'SK-03',
            'tgl_sk_tugas' => '2026-07-01',
            'ket_akt' => null,
            'a_komunal' => '0',
            'anggota_akt_pd' => [],
            'bimbing_pd' => [],
        ];
        // Ensure valid UUID for akt3
        $akt3 = (string) Str::uuid();
        $payload['mou'][0]['akt_pd'][1]['id_akt_pd'] = $akt3;

        simpan_dudi($payload);
        $this->assertNotNull(\App\Models\Mou::find($mou1));
        $this->assertNotNull(\App\Models\Mou::find($mou2));
        $this->assertNotNull(\App\Models\AktPd::find($akt1));
        $this->assertNotNull(\App\Models\AktPd::find($akt3));

        // Second sync: mou2 and akt3 removed in Dapodik
        $updated = $this->makeDudiPayload($f['sekolahId'], $dudiId, $mou1, $akt1, [], []);
        simpan_dudi($updated);

        $this->assertNotNull(\App\Models\Mou::find($mou1));
        $this->assertNull(\App\Models\Mou::find($mou2), 'Removed mou must be soft-deleted');
        $this->assertNotNull(\App\Models\AktPd::find($akt1));
        $this->assertNull(\App\Models\AktPd::find($akt3), 'Removed akt_pd must be soft-deleted');
    }

    public function test_cli_dapodik_simpan_dudi_prunes_removed_anggota_and_bimbing(): void
    {
        $f = $this->createFixtureEntities();

        $dudiId = (string) Str::uuid();
        $mouId = (string) Str::uuid();
        $aktPdId = (string) Str::uuid();
        $ang1 = (string) Str::uuid();
        $ang2 = (string) Str::uuid();
        $bimb1 = (string) Str::uuid();
        $bimb2 = (string) Str::uuid();

        $cmd = new Dapodik();
        $cmd->setOutput(new \Illuminate\Console\OutputStyle(new ArrayInput([]), new BufferedOutput()));

        $user = (object) ['sekolah_id' => $f['sekolahId']];

        $initial = json_decode(json_encode([
            $this->makeDudiPayload(
                $f['sekolahId'],
                $dudiId,
                $mouId,
                $aktPdId,
                [
                    [
                        'id_ang_akt_pd' => $ang1,
                        'nm_pd' => $f['pd1']->nama,
                        'nipd' => $f['pd1']->no_induk,
                        'jns_peran_pd' => '3',
                        'registrasi_peserta_didik' => ['peserta_didik_id' => $f['pd1']->peserta_didik_id],
                    ],
                    [
                        'id_ang_akt_pd' => $ang2,
                        'nm_pd' => $f['pd2']->nama,
                        'nipd' => $f['pd2']->no_induk,
                        'jns_peran_pd' => '3',
                        'registrasi_peserta_didik' => ['peserta_didik_id' => $f['pd2']->peserta_didik_id],
                    ],
                ],
                [
                    [
                        'id_bimb_pd' => $bimb1,
                        'ptk_id' => $f['guru1']->guru_id,
                        'urutan_pembimbing' => 1,
                    ],
                    [
                        'id_bimb_pd' => $bimb2,
                        'ptk_id' => $f['guru2']->guru_id,
                        'urutan_pembimbing' => 2,
                    ],
                ]
            ),
        ]));

        $refMethod = new \ReflectionMethod(Dapodik::class, 'simpan_dudi');
        $refMethod->setAccessible(true);
        $refMethod->invoke($cmd, $initial, $user, null);

        $this->assertNotNull(AnggotaAktPd::find($ang1));
        $this->assertNotNull(AnggotaAktPd::find($ang2));
        $this->assertNotNull(BimbingPd::find($bimb1));
        $this->assertNotNull(BimbingPd::find($bimb2));

        $updated = json_decode(json_encode([
            $this->makeDudiPayload(
                $f['sekolahId'],
                $dudiId,
                $mouId,
                $aktPdId,
                [
                    [
                        'id_ang_akt_pd' => $ang1,
                        'nm_pd' => $f['pd1']->nama,
                        'nipd' => $f['pd1']->no_induk,
                        'jns_peran_pd' => '3',
                        'registrasi_peserta_didik' => ['peserta_didik_id' => $f['pd1']->peserta_didik_id],
                    ],
                ],
                [
                    [
                        'id_bimb_pd' => $bimb1,
                        'ptk_id' => $f['guru1']->guru_id,
                        'urutan_pembimbing' => 1,
                    ],
                ]
            ),
        ]));

        $refMethod->invoke($cmd, $updated, $user, null);

        $this->assertNotNull(AnggotaAktPd::find($ang1));
        $this->assertNull(AnggotaAktPd::find($ang2));
        $this->assertNotNull(BimbingPd::find($bimb1));
        $this->assertNull(BimbingPd::find($bimb2));
    }
}
