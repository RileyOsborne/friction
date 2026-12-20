<?php

if (!function_exists('getContrastColor')) {
    function getContrastColor($hexcolor) {
        if (!$hexcolor) return 'white';
        $hexcolor = str_replace('#', '', $hexcolor);
        if (strlen($hexcolor) === 3) {
            $hexcolor = $hexcolor[0] . $hexcolor[0] . $hexcolor[1] . $hexcolor[1] . $hexcolor[2] . $hexcolor[2];
        }
        $r = hexdec(substr($hexcolor, 0, 2));
        $g = hexdec(substr($hexcolor, 2, 2));
        $b = hexdec(substr($hexcolor, 4, 2));
        $yiq = (($r * 299) + ($g * 587) + ($b * 114)) / 1000;
        return ($yiq >= 128) ? 'black' : 'white';
    }
}

if (!function_exists('safe_broadcast')) {
    /**
     * Dispatch a broadcast event without letting a WebSocket server outage crash the request.
     */
    function safe_broadcast(object $event): void
    {
        try {
            event($event);
        } catch (\Illuminate\Broadcasting\BroadcastException $e) {
            \Illuminate\Support\Facades\Log::warning('Broadcast failed; continuing with polling fallback.', [
                'event' => $event::class,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

if (!function_exists('join_base_url')) {
    /**
     * Build the player-facing base URL (scheme + host + port) for QR codes and Join links.
     * When running locally via localhost/127.0.0.1, substitutes the host machine's LAN IP
     * so phones on the same Wi-Fi can scan the QR code and join immediately.
     */
    function join_base_url(): string
    {
        $override = rtrim((string) env('JOIN_BASE_URL', ''), '/');
        if ($override !== '') {
            return $override;
        }

        $request = request();
        $host = $request->getHost();

        if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            static $lanIp = null;
            if ($lanIp === null) {
                $lanIp = '';
                $sock = @stream_socket_client('udp://8.8.8.8:53', $errno, $errstr, 1);
                if ($sock) {
                    $localName = @stream_socket_get_name($sock, false);
                    fclose($sock);
                    if ($localName && str_contains($localName, ':')) {
                        $candidate = explode(':', $localName)[0];
                        if (filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                            $lanIp = $candidate;
                        }
                    }
                }
            }

            if ($lanIp !== '') {
                $scheme = $request->getScheme();
                $port = $request->getPort();
                $isStandardPort = ($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443);
                return $scheme . '://' . $lanIp . ($isStandardPort ? '' : ':' . $port);
            }
        }

        return $request->getSchemeAndHttpHost();
    }
}
