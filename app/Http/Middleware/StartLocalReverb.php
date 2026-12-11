<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Process\PhpExecutableFinder;
use Throwable;

/**
 * ローカル開発専用: Reverb が起動していなければバックグラウンドで起動する。
 *
 * XAMPP の Apache で動かす場合「アプリ起動時」のフックが無いため、
 * リクエスト時に Reverb のポートを確認し、応答が無ければ
 * `php artisan reverb:start` を Apache から切り離したプロセスとして起動する。
 * APP_ENV=local かつ BROADCAST_CONNECTION=reverb のときだけ動作する。
 */
class StartLocalReverb
{
    /** 起動を試みてから、次に再試行するまでの秒数 */
    private const RETRY_INTERVAL = 30;

    /** 起動後、ポートが開くまで待つ最大秒数 */
    private const WAIT_SECONDS = 5;

    public function handle(Request $request, Closure $next): Response
    {
        if (app()->isLocal() && config('broadcasting.default') === 'reverb' && env('REVERB_AUTOSTART', true)) {
            try {
                $this->ensureRunning();
            } catch (Throwable $e) {
                Log::warning('Reverb の自動起動に失敗しました: '.$e->getMessage());
            }
        }

        return $next($request);
    }

    private function ensureRunning(): void
    {
        $host = (string) config('broadcasting.connections.reverb.options.host', '127.0.0.1');
        $port = (int) config('broadcasting.connections.reverb.options.port', 8080);

        if ($this->isListening($host, $port)) {
            return;
        }

        // 同時リクエストや起動失敗時に何度もプロセスを生成しないよう、時間で間引く
        $lock = storage_path('framework/reverb-autostart.lock');
        if (is_file($lock) && time() - filemtime($lock) < self::RETRY_INTERVAL) {
            return;
        }
        touch($lock);

        $this->spawn();

        // このリクエスト内のブロードキャストが失敗しないよう、起動完了を少し待つ
        $deadline = microtime(true) + self::WAIT_SECONDS;
        while (microtime(true) < $deadline) {
            usleep(200_000);
            if ($this->isListening($host, $port)) {
                Log::info("Reverb を自動起動しました ({$host}:{$port})");

                return;
            }
        }
    }

    private function isListening(string $host, int $port): bool
    {
        $socket = @fsockopen($host, $port, $errno, $errstr, 0.3);
        if ($socket === false) {
            return false;
        }
        fclose($socket);

        return true;
    }

    private function spawn(): void
    {
        $php = (new PhpExecutableFinder)->find(false) ?: 'php';
        // Apache モジュール版では PHP_BINARY が httpd.exe になることがあるため補正
        if (! preg_match('/php(\.exe)?$/i', $php)) {
            $candidate = PHP_BINDIR.DIRECTORY_SEPARATOR.(PHP_OS_FAMILY === 'Windows' ? 'php.exe' : 'php');
            $php = is_file($candidate) ? $candidate : 'php';
        }
        $artisan = base_path('artisan');

        if (PHP_OS_FAMILY === 'Windows') {
            // Start-Process(ShellExecute) で起動し、Apache のソケット等のハンドルを継承させない
            $ps = sprintf(
                "Start-Process -WindowStyle Hidden -WorkingDirectory '%s' -FilePath '%s' -ArgumentList '\"%s\"','reverb:start'",
                str_replace("'", "''", base_path()),
                str_replace("'", "''", $php),
                str_replace("'", "''", $artisan),
            );
            $cmd = 'powershell -NoProfile -NonInteractive -ExecutionPolicy Bypass -Command "'.$ps.'"';
        } else {
            $cmd = sprintf('nohup %s %s reverb:start > /dev/null 2>&1 &', escapeshellarg($php), escapeshellarg($artisan));
        }

        $handle = popen($cmd, 'r');
        if ($handle !== false) {
            pclose($handle);
        }
    }
}
