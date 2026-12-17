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
