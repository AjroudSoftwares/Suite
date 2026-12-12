<?php

// Intentionally empty. opcache.preload points here (ini/extras.ini), and runs at PHP-FPM start, when the cache directory
// is still empty (see App\Kernel::getCacheDir()). Preloading an older cache would mix two releases.
