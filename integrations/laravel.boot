\Illuminate\Support\Facades\Log::listen(
    static function (\Illuminate\Log\Events\MessageLogged $event) {
        $keys = config('services.logivelle.keys', []);
        $explicit = array_key_exists('logivelle_stream', $event->context);
        $stream = $explicit ? $event->context['logivelle_stream'] : config('services.logivelle.default');
        if (!is_string($stream) || empty($keys[$stream])) {
            return;
        }
        if (!$explicit && in_array($event->level, ['debug', 'info', 'notice'], true)
            && $event->message !== 'Logivelle connection test') {
            return;
        }

        \App\Support\Logivelle::send(
            (string) $event->message,
            $event->level,
            (string) config('services.logivelle.url'),
            (string) $keys[$stream],
            app()->environment()
        );
    }
);
