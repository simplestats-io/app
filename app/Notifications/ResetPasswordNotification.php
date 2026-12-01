<?php

namespace App\Notifications;

use App\Concerns\RetriesDelivery;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

class ResetPasswordNotification extends ResetPassword implements ShouldQueue
{
    use Queueable;
    use RetriesDelivery;
}
