<?php
namespace App\Support;

// Validasi URL video eksternal anti-SSRF: hanya http/https publik,
// tanpa kredensial, port standar, host bukan localhost/internal,
// dan semua hasil DNS harus IP publik. Dipakai saat upload URL dan
// sebelum server mengambil file eksternal (download proxy), termasuk
// setiap redirect.
class SafeRemoteUrl {
    public const VIDEO_EXTENSIONS = ['mp4','webm','mov','m4v','ogv','m3u8'];
    // Kembalikan pesan error, atau null bila URL aman.
    // $resolveDns false untuk validasi bentuk saja (test/offline).
    public static function error(?string $url, bool $requireVideoExtension = true, bool $resolveDns = true): ?string {
        $url = trim((string)$url);
        if ($url === '' || strlen($url) > 1000) return 'Video URL is not valid.';
        if (preg_match('/[\x00-\x20\x7f]/',$url)) return 'Video URL is not valid.';
        $parts = parse_url($url);
        if (!$parts || empty($parts['scheme']) || empty($parts['host'])) return 'Video URL is not valid.';
        $scheme = strtolower($parts['scheme']);
        if (!in_array($scheme,['http','https'],true)) return 'Only http:// and https:// video URLs are allowed.';
        if (isset($parts['user']) || isset($parts['pass'])) return 'Video URLs with embedded credentials are not allowed.';
        $port = $parts['port'] ?? null;
        if ($port !== null && $port !== ($scheme === 'https' ? 443 : 80)) return 'Video URLs with non-standard ports are not allowed.';
        $host = trim(strtolower($parts['host']),'[]');
        $host = rtrim($host,'.');
        if ($host === '' || $host === 'localhost' || str_ends_with($host,'.localhost')
            || str_ends_with($host,'.local') || str_ends_with($host,'.internal')
            || str_ends_with($host,'.lan') || str_ends_with($host,'.home')
            || !str_contains($host,'.') && filter_var($host,FILTER_VALIDATE_IP) === false) {
            return 'Video URL host is not allowed.';
        }
        // Bentuk IP alternatif (desimal tunggal, hex, oktal) ditolak:
        // parser lain bisa menafsirkannya sebagai IP internal.
        if (preg_match('/^(0x[0-9a-f]+|\d+)$/i',$host) || preg_match('/^0\d+\./',$host)) {
            return 'Video URL host is not allowed.';
        }
        if ($requireVideoExtension) {
            $ext = strtolower(pathinfo($parts['path'] ?? '',PATHINFO_EXTENSION));
            if (!in_array($ext,self::VIDEO_EXTENSIONS,true)) {
                return 'Video URL must point directly to a video file (MP4, WebM, MOV, M4V, OGV, or HLS .m3u8).';
            }
        }
        // IP literal: harus publik.
        if (filter_var($host,FILTER_VALIDATE_IP)) {
            return self::isPublicIp($host) ? null : 'Video URL host is not allowed.';
        }
        if (!$resolveDns) return null;
        $ips = self::resolve($host);
        if (!$ips) return 'Video URL host could not be resolved.';
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) return 'Video URL host is not allowed.';
        }
        return null;
    }
    public static function isSafe(?string $url, bool $requireVideoExtension = true, bool $resolveDns = true): bool {
        return self::error($url,$requireVideoExtension,$resolveDns) === null;
    }
    // IP publik: bukan privat, reserved, loopback, link-local, multicast.
    public static function isPublicIp(string $ip): bool {
        if (str_contains($ip,':')) {
            // IPv6: tolak loopback, link-local, unique-local, multicast,
            // dan IPv4-mapped yang menunjuk IP non-publik.
            $bin = @inet_pton($ip);
            if ($bin === false) return false;
            if ($ip === '::1' || $ip === '::') return false;
            $first = ord($bin[0]); $second = ord($bin[1]);
            if ($first === 0xff) return false; // multicast
            if ($first === 0xfe && ($second & 0xc0) === 0x80) return false; // link-local fe80::/10
            if (($first & 0xfe) === 0xfc) return false; // unique-local fc00::/7
            if (str_starts_with($bin,"\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff")) {
                return self::isPublicIp(inet_ntop(AF_INET,substr($bin,12)));
            }
            return filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV6) !== false;
        }
        return filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            && !str_starts_with($ip,'169.254.') && !str_starts_with($ip,'100.64.')
            && !preg_match('/^100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\./',$ip); // CGNAT 100.64/10
    }
    // Semua A/AAAA host.
    public static function resolve(string $host): array {
        $ips = [];
        $records = @dns_get_record($host,DNS_A + DNS_AAAA) ?: [];
        foreach ($records as $record) {
            if (!empty($record['ip'])) $ips[] = $record['ip'];
            if (!empty($record['ipv6'])) $ips[] = $record['ipv6'];
        }
        if (!$ips) {
            $byName = @gethostbynamel($host) ?: [];
            $ips = array_merge($ips,$byName);
        }
        return array_values(array_unique($ips));
    }
}
