<?php
declare(strict_types=1);

namespace App\Bot;

use App\Bale\Bot;
use App\Database\ProfileRepository;
use App\Database\LeadRepository;
use App\Database\StateRepository;
use App\Support\Logger;

/** Shared services created once during bootstrap and reused by feature handlers. */
final class BotRuntime
{
    public function __construct(
        public readonly Bot $bot,
        public readonly StateRepository $states,
        public readonly ProfileRepository $profiles,
        public readonly LeadRepository $leads,
        public readonly Logger $logger,
    ) {}
}
