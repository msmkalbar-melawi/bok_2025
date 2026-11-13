<?php if (!defined('BASEPATH')) exit('No direct script access allowed');


class LraController extends CI_Controller
{

    function __contruct()
    {
        parent::__construct();
        
    }
    // public function index()
    // {
    //     $data['anggaran'] = $this->db->query("SELECT 
    //         a.jns_ang AS kode,
    //         (SELECT b.nama FROM tb_status_anggaran AS b WHERE b.kode = a.jns_ang ) AS nama
    //         FROM bok_trdrka AS a GROUP BY jns_ang
    //         ORDER BY kode
    //     ")->result();

    //     $data['page_title'] = 'LRA JKN BOK';
    //     $this->template->set('title', 'LRA JKN BOK');
    //     $this->template->load('template', 'jkn/lra/index', $data);
    // }
    private function isAdmin() {
        $username = strtolower($this->session->userdata('Display_name')); 
    
        return strpos($username, 'admin') === 0 || strpos($username, 'akuntansi') === 0;
    }
    public function index()
    {
        $is_admin = $this->isAdmin();

        $data['is_admin'] = $is_admin;

        if ($is_admin) {
            $data['list_skpd'] = $this->db->query("
                SELECT kd_skpd, nm_skpd
                FROM ms_skpd_jkn
                ORDER BY nm_skpd
            ")->result();
        }

        $data['anggaran'] = $this->db->query("
            SELECT 
                a.jns_ang AS kode,
                (SELECT b.nama FROM tb_status_anggaran b WHERE b.kode = a.jns_ang) AS nama
            FROM bok_trdrka a
            GROUP BY jns_ang
            ORDER BY kode
        ")->result();

        $data['page_title'] = 'LRA JKN BOK';
        $this->template->set('title', 'LRA JKN BOK');
        $this->template->load('template', 'jkn/lra/index', $data);
    }
    function config_skpd()
    {
        $skpd     = $this->session->userdata('kdskpd');
        $sql = "SELECT a.kd_skpd as kd_skpd,a.nm_skpd as nm_skpd FROM ms_skpd_jkn a WHERE a.kd_skpd ='$skpd'";
        $query1 = $this->db->query($sql);
        $ii = 0;
        foreach ($query1->result_array() as $resulte) {
            $result = array(
                'id' => $ii,
                'kd_skpd' => $resulte['kd_skpd'],
                'nm_skpd' => $resulte['nm_skpd']
            );
            $ii++;
        }
        echo json_encode($result);
        // $query1->free_result();
    }
    public function ttd()
    {
        $kd_skpd = $this->session->userdata('kdskpd');
        $sql = "SELECT * FROM ms_ttd WHERE kd_skpd= '$kd_skpd' and kode in ('JKNBOK-KPA','JKNBOK-PA')";

        $mas = $this->db->query($sql);
        $result = array();
        $ii = 0;
        foreach ($mas->result_array() as $resulte) {

            $result[] = array(
                'id' => $ii,
                'nip' => $resulte['nip'],
                'id_ttd' => $resulte['id'],
                'nama' => $resulte['nama'],
                'jabatan' => $resulte['jabatan']
            );
            $ii++;
        }

        echo json_encode($result);
        $mas->free_result();
    }

    public function laporan()
    {
        $this->load->model('laporan','lra');

        $username  = $this->session->userdata('Display_name');
        $is_admin  = stripos($username, 'admin') !== false;
        $tahun     = $this->session->userdata('pcThang');

        $print     = $this->input->get('ctk');
        $periode1  = $this->input->get('periode1');
        $periode2  = $this->input->get('periode2');
        $tgl_ttd   = $this->input->get('tgl_ttd');
        $ttd       = $this->input->get('ttd');
        $jenis     = $this->input->get('jenis');
        $anggaran  = $this->input->get('anggaran');
        $kd_skpd_req = $this->input->get('kd_skpd');
        $semua       = $this->input->get('semua');

        // ========================
        // Tentukan daftar SKPD
        // ========================
        if ($is_admin && $semua == '1') {

            $skpd_list = $this->db->query("
                SELECT kd_skpd 
                FROM ms_skpd_jkn 
                ORDER BY kd_skpd
            ")->result();

            $nama_skpd_label = "SELURUH FKTP";

        } else {

            if ($is_admin && !empty($kd_skpd_req)) {
                $kd_skpd = $kd_skpd_req;
            } else {
                $kd_skpd = $this->session->userdata('kdskpd');
            }

            $skpd_list = [(object)['kd_skpd' => $kd_skpd]];

            $nm = $this->db->query("
                SELECT nm_skpd 
                FROM ms_skpd_jkn 
                WHERE kd_skpd='$kd_skpd'
            ")->row();

            $nama_skpd_label = strtoupper($nm->nm_skpd);
        }

        // ========================
        // Ambil Data & Agregasi
        // ========================
        $dataGabungan = [];

        foreach ($skpd_list as $row) {

            $query = $this->lra
                ->type($jenis)
                ->skpd($row->kd_skpd)
                ->periode([$periode1,$periode2])
                ->jenisAnggaran($anggaran)
                ->rekening(6)->union()
                ->rekening(5)->union()
                ->rekening(4)->union()
                ->rekening(3)->union()
                ->rekening(2)
                ->get();

            foreach ($query->result_array() as $r) {

                $key = $r['kd_sub_kegiatan'].'|'.$r['kd_rek6'];

                if (!isset($dataGabungan[$key])) {
                    $dataGabungan[$key] = $r;
                } else {
                    $dataGabungan[$key]['anggaran'] += $r['anggaran'];
                    $dataGabungan[$key]['realisasi'] += $r['realisasi'];
                }
            }
        }

        // ========================
        // Data TTD
        // ========================
        $datattd = $this->db->query("SELECT * FROM ms_ttd WHERE id='$ttd'")->row();

        // ================= HEADER =================
        $judul = ($jenis == 'jkn') ? 'KAPITASI JKN' : 'BOK';

        $cRet = "<table style=\"border-collapse:collapse;font-family: Times New Roman; font-size:12px\" width=\"100%\" align=\"center\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\">
        <tr>
            <td align=\"center\" style=\"font-size:14px\" width=\"93%\">&nbsp;</td>
            </tr>
            <tr>
            <td align=\"center\" style=\"font-size:14px\" width=\"93%\">&nbsp;&nbsp;&nbsp;&nbsp;<strong>PEMERINTAH KABUPATEN MELAWI </strong></td></tr>
            <tr>
            <td align=\"center\" style=\"font-size:14px\" >&nbsp;&nbsp;&nbsp;&nbsp;<strong>PERIODE ".strtoupper($this->tukd_model->tanggal_format_indonesia($periode1)) ." S.D ".strtoupper($this->tukd_model->tanggal_format_indonesia($periode2)) ."<br>TAHUN ANGGARAN $tahun</strong></td></tr>
            <tr>
            <td align=\"center\" style=\"font-size:14px\" >&nbsp;&nbsp;&nbsp;&nbsp;<strong>&nbsp;</strong></td></tr>
            </table>
            ";

            $cRet .= "<table style=\"border-collapse:collapse;\" width=\"100%\" align=\"center\" border=\"1\" cellspacing=\"1\" cellpadding=\"1\">
            <tr>
                <td align=\"center\" colspan=\"16\" style=\"font-size:14px;border: solid 1px white;\"> <b>LAPORAN REALISASI DANA $judul PADA FKTP $nama_skpd_label</b></td>
            </tr>
            <tr>
                <td align=\"left\" colspan=\"12\" style=\"font-size:12px;border: solid 1px white;\">&nbsp;</td>
                <td align=\"left\" colspan=\"4\" style=\"font-size:12px;border: solid 1px white;\"></td>
            </tr>
            <tr>
                <td align=\"left\" colspan=\"12\" style=\"font-size:12px;border: solid 1px white;\">&nbsp;</td>
                <td align=\"left\" colspan=\"4\" style=\"font-size:12px;border: solid 1px white;\"></td>
            </tr>
            </table>
            <table style=\"border-collapse:collapse; border-color: black;\" width=\"100%\" align=\"center\" border=\"1\" cellspacing=\"1\" cellpadding=\"1\" >
            <thead> 
            <tr>
            <td align=\"center\" width=\"20%\" style=\"font-size:12px;font-weight:bold;\">Sub Kegiatan</td>
                <td align=\"center\" width=\"10%\" style=\"font-size:12px;font-weight:bold;\">Kode Rekening</td>
                <td align=\"center\" width=\"28%\" style=\"font-size:12px;font-weight:bold\">Nama Rekening</td>
    
                <td align=\"center\" width=\"12%\" style=\"font-size:12px;font-weight:bold\">Jumlah Anggaran(Rp)</td>
                <td align=\"center\" width=\"12%\" style=\"font-size:12px;font-weight:bold\">Jumlah Realisasi(Rp)</td>
                <td align=\"center\" width=\"10%\" style=\"font-size:12px;font-weight:bold\">Selisih/Kurang</td>
                <td align=\"center\" width=\"5%\" style=\"font-size:12px;font-weight:bold\">%</td>
            </tr>
            <tr>
            <td align=\"center\"  style=\"font-size:12px;border-top:solid 1px black\">1</td>
            <td align=\"center\"  style=\"font-size:12px;border-top:solid 1px black\">1</td>
            <td align=\"center\"  style=\"font-size:12px;border-top:solid 1px black\">2</td>
            <td align=\"center\"  style=\"font-size:12px;border-top:solid 1px black\">3</td>
            <td align=\"center\"  style=\"font-size:12px;border-top:solid 1px black\">4</td>
            <td align=\"center\"  style=\"font-size:12px;border-top:solid 1px black\">5</td>
            <td align=\"center\"  style=\"font-size:12px;border-top:solid 1px black\">6</td>
            </tr>
            </thead>";

        $totalanggaran = 0;
        $totalrealisasi = 0;

        foreach ($dataGabungan as $r) {

            $selisih = $r['anggaran'] - $r['realisasi'];
            $persen = ($r['anggaran'] == 0) ? 0 : ($r['realisasi'] / $r['anggaran']) * 100;

            $totalanggaran += $r['anggaran'];
            $totalrealisasi += $r['realisasi'];

            $cRet .= "<tr>
            <td align=\"left\"  style=\"font-size:12px;border-top:solid 1px black\"> {$r['nm_sub_kegiatan']}</td>
            <td align=\"left\"  style=\"font-size:12px;border-top:solid 1px black\">{$r['kd_rek6']}</td>
            <td align=\"left\"  style=\"font-size:12px;border-top:solid 1px black\">{$r['nm_rek6']}</td>
            <td align=\"left\"  style=\"font-size:12px;border-top:solid 1px black\">" . number_format($r['anggaran'], 2, ",", ".") . "</td>
            <td align=\"left\"  style=\"font-size:12px;border-top:solid 1px black\">". number_format($r['realisasi'],2,",",".") ."</td>
            <td align=\"left\"  style=\"font-size:12px;border-top:solid 1px black\">".number_format($selisih,2,",",".") ."</td>
            <td align=\"left\"  style=\"font-size:12px;border-top:solid 1px black\">" . number_format($persen, 2, ",", ".") . "</td>
            </tr>";
        }

        $persentot = ($totalanggaran == 0) ? 0 : ($totalrealisasi / $totalanggaran) * 100;

        $cRet .= "<tr>
        <td align=\"left\" colspan=\"3\" style=\"font-size:12px;border-top:solid 1px black\">Total Belanja</td>
        <td align=\"left\"  style=\"font-size:12px;border-top:solid 1px black\">" . number_format($totalanggaran, 2, ",", ".") . "</td>
        <td align=\"left\"  style=\"font-size:12px;border-top:solid 1px black\">" . number_format($totalrealisasi, 2, ",", ".") . "</td>
        <td align=\"left\"  style=\"font-size:12px;border-top:solid 1px black\">" . number_format($totalanggaran - $totalrealisasi, 2, ",", ".") . "</td>
        <td align=\"left\"  style=\"font-size:12px;border-top:solid 1px black\">" . number_format($persentot, 2, ",", ".") . "</td>
        </tr>";
        $cRet .= " </table>";

        // ================= TTD =================
        $cRet .= "<table style=\"border-collapse:collapse;\" width=\"100%\" align=\"center\" border=\"0\" cellspacing=\"0\" cellpadding=\"4\">
        <tr>
        <td align=\"center\" width=\"50%\"></td>
        <td align=\"center\" width=\"50%\">Nanga Pinoh, " . $this->tukd_model->tanggal_format_indonesia($tgl_ttd) . "</td>
        </tr>
        <tr>
        <td align=\"center\" width=\"50%\"></td>
        <td align=\"center\" width=\"50%\">$datattd->jabatan</td>
        </tr>
        <tr>
        <td align=\"center\" width=\"50%\">&nbsp;</td>
        <td align=\"center\" width=\"50%\"></td>
        </tr>
        <tr>
        <td align=\"center\" width=\"50%\">&nbsp;</td>
        <td align=\"center\" width=\"50%\"></td>
        </tr>

        <tr>
                <td align=\"center\" width=\"50%\" style=\"font-size:14px;border: solid 1px white;\"><b><u></u></b><br></td>
                <td align=\"center\" width=\"50%\" style=\"font-size:14px;border: solid 1px white;\"><b><u>$datattd->nama</u></b><br></td>
            </tr>
            <tr>
                <td align=\"center\" width=\"50%\" style=\"font-size:14px;border: solid 1px white;\"></td>
                 <td align=\"center\" width=\"50%\" style=\"font-size:14px;border: solid 1px white;\">NIP.$datattd->nip</td>
            </tr>
            </table>";

        if ($print == 0) {
            echo "<title>LRA</title>";
            echo $cRet;
        } else if ($print == 1) {
            $this->support->_mpdf_margin('', $cRet, 10, 10, 10, 0);
        }
    }
}
