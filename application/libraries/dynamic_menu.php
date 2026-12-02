
<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

class Dynamic_menu
{
    private $ci;

    function __construct()
    {
        $this->ci =& get_instance();
        $this->ci->load->database();
        $this->ci->load->helper(array('url', 'html'));
        $this->ci->load->library('session');
    }

    function build_menu($table = '', $type = '0', $otori = '0')
    {
        $user = $this->ci->session->userdata('pcUser');

        // Jangan tampilkan menu jika belum login
        if (empty($user)) {
            return '';
        }

        // Ambil menu dan hak akses pengguna
        $sql = "
            SELECT
                a.id,
                a.title,
                a.link_type,
                a.page_id,
                a.module_name,
                a.url,
                a.uri,
                a.dyn_group_id,
                a.position,
                a.target,
                a.parent_id,
                a.is_parent,
                b.akses AS show_menu
            FROM dyn_menu a
            INNER JOIN otori b ON a.id = b.menu_id
            WHERE b.user_id = ?
            ORDER BY a.position, a.id
        ";

        $query = $this->ci->db->query($sql, array($user));

        if (!$query || $query->num_rows() == 0) {
            return '';
        }

        $menu = array();

        foreach ($query->result() as $row) {
            $menu[$row->id] = array(
                'id'        => $row->id,
                'title'     => $row->title,
                'url'       => $row->url,
                'parent'    => $row->parent_id,
                'is_parent' => $row->is_parent,
                'show'      => $row->show_menu,
                'position'  => $row->position,
                'target'    => $row->target
            );
        }

        $query->free_result();

        $html = '<div id="menu">';
        $html .= '<ul class="menu">';

        foreach ($menu as $id => $item) {

            // Hanya menu utama
            if ((string) $item['parent'] !== '0') {
                continue;
            }

            if (!$this->is_visible($item)) {
                continue;
            }

            $html .= $this->render_item($menu, $id, array());
        }

        $html .= '</ul>';
        $html .= '</div>';

        return $html;
    }

    private function is_visible($item)
    {
        $value = strtolower(trim((string) $item['show']));

        return in_array($value, array('1', 'true', 'yes', 'y'), true);
    }

    private function render_item($menu, $id, $visited)
    {
        if (!isset($menu[$id]) || isset($visited[$id])) {
            return '';
        }

        $visited[$id] = true;
        $item = $menu[$id];

        if (!$this->is_visible($item)) {
            return '';
        }

        $children = '';

        foreach ($menu as $child_id => $child) {
            if ((string) $child['parent'] === (string) $id) {
                $children .= $this->render_item(
                    $menu,
                    $child_id,
                    $visited
                );
            }
        }

        $has_children = ($children !== '');

        $attributes = array();

        if ($has_children || $item['is_parent']) {
            $attributes['class'] = 'parent';
        }

        if (!empty($item['target'])) {
            $allowed_targets = array(
                '_self', '_blank', '_parent', '_top'
            );

            if (in_array($item['target'], $allowed_targets, true)) {
                $attributes['target'] = $item['target'];

                if ($item['target'] === '_blank') {
                    $attributes['rel'] = 'noopener noreferrer';
                }
            }
        }

        $url = trim((string) $item['url']);

        if ($url === '') {
            $url = '#';
        }

        $title = htmlspecialchars(
            (string) $item['title'],
            ENT_QUOTES,
            'UTF-8'
        );

        $html = '<li>';

        $html .= anchor(
            $url,
            '<span>' . $title . '</span>',
            $attributes
        );

        if ($has_children) {
            $html .= '<div><ul>';
            $html .= $children;
            $html .= '</ul></div>';
        }

        $html .= '</li>';

        return $html;
    }

    // Kompatibilitas dengan pemanggilan lama
    function get_childs($menu, $parent_id, $tampung = array())
    {
        $html = '';

        foreach ($menu as $id => $item) {
            if ((string) $item['parent'] === (string) $parent_id) {
                $html .= $this->render_item($menu, $id, array());
            }
        }

        return $html;
    }
}

/* End of file Dynamic_menu.php */
