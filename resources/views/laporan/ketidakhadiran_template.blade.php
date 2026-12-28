<table>
  <tr>
    <th colspan="8" style="font-weight: bold; font-size: 13px;">TEMPLATE IMPORT KETIDAKHADIRAN — {{ $rombel['nama'] ?? '-' }}</th>
  </tr>
  <tr>
    <td colspan="8">Semester: {{ $semesterNama }} | Petunjuk: Ubah hanya kolom SAKIT, IZIN, ALPA, dan TERLAMBAT (angka bulat 0-366). Jangan ubah kolom ANGGOTA_ROMBEL_ID.</td>
  </tr>
  <tr>
    <th>NO</th>
    <th>NISN</th>
    <th>NAMA PESERTA DIDIK</th>
    <th>SAKIT</th>
    <th>IZIN</th>
    <th>ALPA</th>
    <th>TERLAMBAT</th>
    <th>ANGGOTA_ROMBEL_ID</th>
  </tr>
  @foreach($siswa as $idx => $item)
    <tr>
      <td>{{ $idx + 1 }}</td>
      <td>{{ $item['nisn'] }}</td>
      <td>{{ $item['nama'] }}</td>
      <td>{{ $item['sakit'] }}</td>
      <td>{{ $item['izin'] }}</td>
      <td>{{ $item['alpa'] }}</td>
      <td>{{ $item['terlambat'] ?? 0 }}</td>
      <td>{{ $item['anggota_rombel_id'] }}</td>
    </tr>
  @endforeach
</table>
