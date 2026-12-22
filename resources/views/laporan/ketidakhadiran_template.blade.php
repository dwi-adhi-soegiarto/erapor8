<table>
  <tr>
    <th colspan="7" style="font-weight: bold; font-size: 13px;">TEMPLATE IMPORT KETIDAKHADIRAN — {{ $rombel['nama'] ?? '-' }}</th>
  </tr>
  <tr>
    <td colspan="7">Semester: {{ $semesterNama }} | Petunjuk: Ubah hanya kolom SAKIT, IZIN, dan ALPA (angka bulat 0-366). Jangan ubah kolom ANGGOTA_ROMBEL_ID.</td>
  </tr>
  <tr>
    <th>NO</th>
    <th>NISN</th>
    <th>NAMA PESERTA DIDIK</th>
    <th>SAKIT</th>
    <th>IZIN</th>
    <th>ALPA</th>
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
      <td>{{ $item['anggota_rombel_id'] }}</td>
    </tr>
  @endforeach
</table>
