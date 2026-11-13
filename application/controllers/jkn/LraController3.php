<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

class LraController extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
    }

    private function isAdmin()
    {
        $username = strtolower($this->session->userdata('username'));
        return $username === 'admin' || $username === 'superadmin';
    }

    public function index()
    {
        $data['anggaran'] = $this->db->query("
            SELECT 
                a.jns_ang AS kode,
                (SELECT b.nama FROM tb_status_anggaran b WHERE b.kode = a.jns_ang) AS nama
            FROM bok_trdrka a
            GROUP BY jns_ang
            ORDER BY kode
        ")->result();

        $this->template->set('title', 'LRA JKN BOK');
        $this->template->load('template', 'jkn/lra/index', $data);
    }

    public function config_skpd()
    {
        $skpd = $this->session->userdata('kdskpd');

        $result = $this->db->query("
            SELECT kd_skpd, nm_skpd
            FROM ms_skpd_jkn
            WHERE kd_skpd = ?
        ", [$skpd])->row_array();

        $this->output->set_content_type('application/json')
                     ->set_output(json_encode($result ?: []));
    }

    public function list_skpd()
    {
        if ($this->isAdmin()) {
            $data = $this->db->query("
                SELECT kd_skpd, nm_skpd 
                FROM ms_skpd_jkn
                ORDER BY nm_skpd
            ")->result();
        } else {
            $kd_skpd = $this->session->userdata('kdskpd');

            $data = $this->db->query("
                SELECT kd_skpd, nm_skpd 
                FROM ms_skpd_jkn
                WHERE kd_skpd = ?
            ", [$kd_skpd])->result();
        }

        $this->output->set_content_type('application/json')
                     ->set_output(json_encode($data));
    }

    public function ttd()
    {
        $kd_skpd = $this->input->get('kd_skpd') 
                  ?: $this->session->userdata('kdskpd');

        $data = $this->db->query("
            SELECT 
                id AS id_ttd,
                nip,
                nama,
                jabatan
            FROM ms_ttd
            WHERE kd_skpd = ?
            AND kode IN ('JKNBOK-KPA','JKNBOK-PA')
        ", [$kd_skpd])->result();

        $this->output->set_content_type('application/json')
                     ->set_output(json_encode($data));
    }

    public function laporan()
    {
        ini_set('memory_limit','512M');
        set_time_limit(300);

        $this->load->model('laporan','lra');

        $kd_skpd  = $this->input->get('kd_skpd') ?: $this->session->userdata('kdskpd');
        $periode1 = $this->input->get('periode1');
        $periode2 = $this->input->get('periode2');
        $tgl_ttd  = $this->input->get('tgl_ttd');
        $ttd      = $this->input->get('ttd');
        $jenis    = $this->input->get('jenis');
        $anggaran = $this->input->get('anggaran');
        $print    = $this->input->get('ctk');
        $tahun    = $this->session->userdata('pcThang');

        if(!$periode1 || !$periode2 || !$tgl_ttd || !$ttd || !$jenis || !$anggaran){
            show_error('Parameter tidak lengkap');
        }

        $datattd = $this->db->query("
            SELECT nama, nip, jabatan 
            FROM ms_ttd 
            WHERE kd_skpd=? AND id=?
        ", [$kd_skpd, $ttd])->row();

        $jabatan = $datattd->jabatan;
        $nama_ttd = $datattd->nama;
        $nip = $datattd->nip;

        // =========================
        // Ambil Data Laporan
        // =========================
        if ($jenis == 'jkn') {
            $judul = 'KAPITASI JKN';

            $dataisian = $this->lra
                ->skpd($kd_skpd)
                ->periode([$periode1,$periode2])
                ->jenisAnggaran($anggaran)
                ->rekening(6)->union()
                ->rekening(5)->union()
                ->rekening(4)->union()
                ->rekening(3)->union()
                ->rekening(2)
                ->get();

            $nm_skpd = ($kd_skpd == 'ALL')
                ? (object)['nm_skpd'=>'SEMUA FKTP']
                : $this->db->query("SELECT nm_skpd FROM ms_skpd_jkn WHERE kd_skpd=?",[$kd_skpd])->row();

        } else {
            $judul = 'BOK';

            $dataisian = $this->lra
                ->type('bok')
                ->skpd($kd_skpd)
                ->periode([$periode1,$periode2])
                ->jenisAnggaran($anggaran)
                ->rekening(6)->union()
                ->rekening(5)->union()
                ->rekening(4)->union()
                ->rekening(3)->union()
                ->rekening(2)
                ->get();

            $nm_skpd = ($kd_skpd == 'ALL')
                ? (object)['nm_skpd'=>'SEMUA FKTP']
                : $this->db->query("SELECT nm_skpd FROM ms_skpd_bok WHERE kd_skpd=?",[$kd_skpd])->row();
        }

        $totalanggaran = 0;
        $totalrealisasi = 0;

        ob_start();
?>
<style>
body{font-family:Times New Roman;font-size:12px}
table{border-collapse:collapse;width:100%}
th,td{border:1px solid #000;padding:4px}
th{text-align:center}
</style>

<h3 align="center">
PEMERINTAH KABUPATEN MELAWI<br>
LAPORAN REALISASI DANA <?= $judul ?><br>
PERIODE <?= strtoupper($this->tukd_model->tanggal_format_indonesia($periode1)) ?>
 s.d <?= strtoupper($this->tukd_model->tanggal_format_indonesia($periode2)) ?><br>
TAHUN ANGGARAN <?= $tahun ?>
</h3>

<h4 align="center">FKTP <?= htmlspecialchars($nm_skpd->nm_skpd) ?></h4>

<table>
<thead>
<tr>
<th>Sub Kegiatan</th>
<th>Kode</th>
<th>Nama Rekening</th>
<th>Anggaran</th>
<th>Realisasi</th>
<th>Selisih</th>
<th>%</th>
</tr>
</thead>
<tbody>
<?php foreach($dataisian->result_array() as $r):

    $persen = ($r['anggaran']==0)?0:($r['realisasi']/$r['anggaran']*100);

    if($r['urut']=='1' && substr($r['kd_rek6'],0,1)=='5'){
        $totalanggaran += $r['anggaran'];
        $totalrealisasi += $r['realisasi'];
    }
?>
<tr>
<td><?= $r['urut']=='1' ? $r['kd_sub_kegiatan'].'<br>'.$r['nm_sub_kegiatan'] : '' ?></td>
<td><?= $r['kd_rek6'] ?></td>
<td><?= $r['nm_rek6'] ?></td>
<td align="right"><?= number_format($r['anggaran'],2,',','.') ?></td>
<td align="right"><?= number_format($r['realisasi'],2,',','.') ?></td>
<td align="right"><?= number_format($r['anggaran']-$r['realisasi'],2,',','.') ?></td>
<td align="right"><?= number_format($persen,2,',','.') ?></td>
</tr>
<?php endforeach; ?>
<tr>
<th colspan="3">TOTAL BELANJA</th>
<th><?= number_format($totalanggaran,2,',','.') ?></th>
<th><?= number_format($totalrealisasi,2,',','.') ?></th>
<th><?= number_format($totalanggaran-$totalrealisasi,2,',','.') ?></th>
<th>
<?=
$totalanggaran==0?0:number_format(($totalrealisasi/$totalanggaran*100),2,',','.')
?>
</th>
</tr>
</tbody>
</table>

<br><br>
<table width="100%" border="0">
<tr>
<td width="50%"></td>
<td align="center">
Nanga Pinoh, <?= $this->tukd_model->tanggal_format_indonesia($tgl_ttd) ?><br>
<?= $jabatan ?><br><br><br>
<b><u><?= $nama_ttd ?></u></b><br>
NIP. <?= $nip ?>
</td>
</tr>
</table>
<?php
$html = ob_get_clean();

        if ($print == 0) {
            echo "<title>LRA</title>".$html;
        } elseif ($print == 1) {
            $this->support->_mpdf_margin('', $html, 10,10,10,'0');
        } else {
            echo "Export Excel sedang dalam pengembangan";
        }
    }
}