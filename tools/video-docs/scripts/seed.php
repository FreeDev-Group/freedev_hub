<?php

use App\Models\Project;
use App\Models\ProjectEvaluation;
use App\Models\Submission;
use App\Models\User;
use App\Services\System\SystemSettings;
use Carbon\Carbon;
use Database\Seeders\DemoCatalogSeeder;
use Database\Seeders\DemoEvaluationSeeder;
use Database\Seeders\DemoProjectSeeder;
use Database\Seeders\DemoReviewSeeder;
use Database\Seeders\DemoSystemSeeder;
use Database\Seeders\DemoUserSeeder;
use Database\Seeders\EvaluationTemplateSeeder;
use Database\Seeders\MentorshipReferenceSeeder;
use Database\Seeders\ResourceCategorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

$app = require __DIR__.'/bootstrap.php';
$run = getenv('VIDEO_RUN_DIR');
if (User::exists()) {
    throw new RuntimeException('Video seeding requires a fresh database.');
}
// Stable content and dates, but authentication uses the real clock for valid TOTP.
fake()->seed(20261207);
Carbon::setTestNow('2026-12-07 10:00:00 UTC');
Notification::fake();
foreach ([RolesAndPermissionsSeeder::class, EvaluationTemplateSeeder::class, ResourceCategorySeeder::class, MentorshipReferenceSeeder::class,
    DemoUserSeeder::class, DemoCatalogSeeder::class, DemoProjectSeeder::class, DemoReviewSeeder::class,
    DemoEvaluationSeeder::class, DemoSystemSeeder::class] as $seeder) {
    $app->make($seeder)->run();
}
Carbon::setTestNow();

$password = Str::password(32);
$secret = (new Google2FA)->generateSecretKey();
$accounts = [];
foreach (User::orderBy('id')->get() as $index => $user) {
    $role = match ($user->email) {
        'admin@freedev.test' => 'admin',
        'mentor@freedev.test' => 'mentor',
        'mentee@freedev.test' => 'mentee',
        'superadmin@freedev.test' => 'root',
        default => null,
    };
    $user->forceFill([
        'email' => ($role ?? 'participant-'.($index + 1)).'@video.freedev.test',
        'password' => $password,
        'activated_at' => $user->activated_at ?? now(),
        'locale' => getenv('VIDEO_LANGUAGE'),
        'remember_token' => null,
        'notification_preferences' => [],
    ]);
    if ($role === 'root') {
        $user->forceFill(['two_factor_secret' => encrypt($secret), 'two_factor_recovery_codes' => encrypt('[]'), 'two_factor_confirmed_at' => now()]);
    }
    $user->save();
    if ($role) {
        $accounts[$role] = ['email' => $user->email, 'password' => $password, 'id' => $user->id];
    }
}
$accounts['root']['secret'] = $secret;
app(SystemSettings::class)->update('general', ['general.default_locale' => getenv('VIDEO_LANGUAGE')], null);
$manifest = [
    'accounts' => $accounts,
    'project' => Project::where('name', 'Community website')->sole()->id,
    'review' => Submission::whereDoesntHave('review')->firstOrFail()->id,
    'evaluation' => ProjectEvaluation::where('mentee_id', $accounts['mentee']['id'])->firstOrFail()->id,
];
file_put_contents($run.'/fixtures.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
chmod($run.'/fixtures.json', 0600);
