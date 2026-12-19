\Illuminate\Support\Facades\Log::listen(
    static function (\Illuminate\Log\Events\MessageLogged $event) {
        if (in_array($event->level, ['debug', 'info', 'notice'], true)
            && $event->message !== 'Logivelle connection test') {
            return;
        }

        \App\Support\Logivelle::send(
            (string) $event->message,
            $event->level,
            (string) config('services.logivelle.url'),
            (string) config('services.logivelle.key'),
            app()->environment()
        );
    }
);
