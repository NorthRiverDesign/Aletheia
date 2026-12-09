<?php

use App\Models\User;
use App\Services\Businesses\BusinessScreen;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('aletheia:admin {email} {--revoke : Remove admin access instead of granting it}', function (string $email) {
    $user = User::where('email', $email)->first();

    if ($user === null) {
        $this->error("No user is registered with {$email}.");

        return 1;
    }

    $user->forceFill(['is_admin' => ! $this->option('revoke')])->save();

    $this->info($user->is_admin
        ? "{$user->name} can now moderate the catalog, run analyses, and review findings."
        : "{$user->name} is no longer an admin.");

    return 0;
})->purpose('Grant or revoke admin access for a user');

Artisan::command('aletheia:ban {email} {--reason= : Why the account is suspended} {--lift : Restore access instead of banning}', function (string $email) {
    $user = User::where('email', $email)->first();

    if ($user === null) {
        $this->error("No user is registered with {$email}.");

        return 1;
    }

    if ($this->option('lift')) {
        $user->unban();
        $this->info("{$user->name} can sign in again.");

        return 0;
    }

    if ($user->is_admin) {
        $this->error("{$user->name} is an admin. Revoke admin access first with aletheia:admin --revoke.");

        return 1;
    }

    $reason = $this->option('reason');
    $user->ban(is_string($reason) && $reason !== '' ? $reason : null);

    $this->info("{$user->name} is banned. Their votes were removed and pending suggestions rejected.");

    return 0;
})->purpose('Ban a member, or lift a ban');

Artisan::command('aletheia:screen-businesses {--area=* : Area keys from config/businesses.php; all when left out} {--file=* : Local PPP CSV files to read instead of downloading; list every file, since businesses flagged only by a missing one are removed}', function (BusinessScreen $screen) {
    $areas = config()->array('businesses.areas');
    $chosen = (array) $this->option('area') ?: array_keys($areas);
    $files = array_values((array) $this->option('file'));
    $unknown = array_diff($chosen, array_keys($areas));

    if ($unknown !== []) {
        $this->error('Unknown area: '.implode(', ', $unknown).'. Areas are configured in config/businesses.php.');

        return 1;
    }

    foreach ($chosen as $key) {
        $this->info("Screening {$areas[$key]['name']}. The PPP files are large, so this takes a few minutes.");

        $result = $screen->run($areas[$key], $files);

        $this->table(['Checked', 'Flagged', 'On the map', 'No map point', 'Removed', 'Kept as targets'], [[
            $result['checked'], $result['flagged'], $result['placed'], $result['unplaced'], $result['removed'], $result['kept'],
        ]]);

        if ($result['borrowers_elsewhere'] > 0) {
            $this->comment("{$result['borrowers_elsewhere']} PPP loans for projects here went to borrowers with an address in another state.");
        }
    }

    return 0;
})->purpose('Screen businesses in public records against fraud-vector patterns and map the ones that match');
