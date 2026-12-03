<?php
require_once ROOT_PATH . '/core/Controller.php';
require_once ROOT_PATH . '/app/models/ActivityLog.php';
require_once ROOT_PATH . '/app/models/User.php';

/**
 * RealtimeController -- "denyut" ringan untuk penyegaran otomatis tampilan
 * (public/assets/js/realtime.js). Hosting produksi shared cPanel (tanpa WebSocket),
 * jadi dipakai polling pendek ber-kursor.
 *
 *   GET /realtime/poll?since=<kursor>[&bell=1]
 *     -> {ok, cursor, changed, [reset], [bell, bellCount]}
 *
 * Prinsip:
 *  - Sinyal perubahan = baris BARU di activity_logs (hampir semua aksi simpan/ubah/hapus/
 *    setujui sudah tercatat di sana). Respons hanya berisi ANGKA, bukan isi log, sehingga
 *    tidak membocorkan data lintas-scope; isi halaman tetap diambil lewat halaman biasa
 *    yang sudah dibatasi izin & scope.
 *  - TIDAK memperpanjang sesi (idle timeout tetap berlaku) -- auth dicek manual di sini,
 *    tanpa Middleware::requireAuth() yang menyegarkan last_activity.
 *  - Kunci sesi PHP dilepas (session_write_close) sebelum query, supaya polling tidak
 *    menahan request lain milik user yang sama.
 */
class RealtimeController extends Controller
{
    public function __construct()
    {
        // Sengaja kosong: lihat catatan kelas (auth manual di poll()).
    }

    public function poll(): void
    {
        header('Cache-Control: no-store, max-age=0');

        $uid = (int) ($_SESSION['user_id'] ?? 0);
        if ($uid <= 0) {
            $this->json(['ok' => false, 'reason' => 'auth'], 401);
        }
        $last = (int) ($_SESSION['last_activity'] ?? 0);
        if ($last > 0 && (time() - $last) > SESSION_TIMEOUT) {
            $this->json(['ok' => false, 'reason' => 'expired'], 401);
        }
        $user = (new User())->find($uid);
        if (!$user || ($user['status'] ?? '') !== 'active') {
            $this->json(['ok' => false, 'reason' => 'auth'], 401);
        }

        // Lepas kunci sesi; $_SESSION tetap terbaca di memori (can() dkk. aman).
        session_write_close();

        $since = max(0, (int) ($_GET['since'] ?? 0));
        $wantBell = ($_GET['bell'] ?? '') === '1';

        $ev = (new ActivityLog())->eventsSince($since);
        $out = ['ok' => true, 'cursor' => $ev['cursor'], 'changed' => $ev['changed']];
        if ($ev['cursor'] < $since) {
            // Tabel log di-reset/dipangkas: sinkron ulang kursor saja, tanpa penyegaran.
            $out['reset'] = true;
            $out['changed'] = 0;
        }

        // Lonceng dihitung hanya bila ada perubahan (atau diminta berkala oleh klien).
        if ($wantBell || $out['changed'] > 0) {
            require_once ROOT_PATH . '/app/models/DashboardStat.php';
            $topbarAlerts = (new DashboardStat())->activeAlerts();
            ob_start();
            require ROOT_PATH . '/app/views/layouts/_bell.php';
            $out['bell'] = ob_get_clean();
            $out['bellCount'] = count($topbarAlerts);
        }

        $this->json($out);
    }
}
