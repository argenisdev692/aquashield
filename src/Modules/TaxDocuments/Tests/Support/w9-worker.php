<?php

declare(strict_types=1);

/*
 * The second party of W9PostgresConcurrencyTest. It runs as its own process, so
 * it holds its own PostgreSQL connection and can really wait for a lock.
 *
 * Arguments: operation, form or payee id, private disk folder, acting user id.
 * Prints one JSON line: its backend pid and how the operation ended.
 */

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Modules\TaxDocuments\Actions\DeleteW9DraftAction;
use Modules\TaxDocuments\Actions\SaveW9DraftAction;
use Modules\TaxDocuments\Actions\SignW9Action;
use Modules\TaxDocuments\Models\TaxPayee;
use Modules\TaxDocuments\Models\W9Form;
use Shared\Domain\Ports\HtmlPdfPort;

$root = dirname(__DIR__, 5);

require $root.'/vendor/autoload.php';

/** @var Application $app */
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $operation, $id, $disk, $actorId] = $argv;

// The same private folder the test faked, and no real PDF rendering.
config(['filesystems.disks.r2_private' => ['driver' => 'local', 'root' => $disk, 'bucket' => 'private-testing', 'throw' => true]]);
app()->instance(HtmlPdfPort::class, new class implements HtmlPdfPort
{
    public function render(string $html, array $variables = []): string
    {
        return '%PDF-1.7 from the second connection';
    }
});

// A test that goes wrong fails instead of hanging.
DB::statement("set lock_timeout = '30s'");
$pid = (int) DB::scalar('select pg_backend_pid()');

try {
    $actor = User::query()->findOrFail((int) $actorId);

    // Read before acting, as a request does: the row may change before it is locked.
    if ($operation === 'create') {
        app(SaveW9DraftAction::class)->create(TaxPayee::query()->findOrFail((int) $id), [], $actor);
    } else {
        $form = W9Form::query()->findOrFail((int) $id);

        match ($operation) {
            'delete' => app(DeleteW9DraftAction::class)->execute($form),
            'update' => app(SaveW9DraftAction::class)->update($form, ['address' => '200 Changed Street'], $actor),
            'sign' => app(SignW9Action::class)->electronically($form, 'data:image/png;base64,AAAA', $form->contentSha256(), $actor, null, null),
        };
    }

    $result = ['pid' => $pid, 'outcome' => 'done', 'message' => ''];
} catch (Throwable $exception) {
    $result = ['pid' => $pid, 'outcome' => $exception::class, 'message' => $exception->getMessage()];
}

echo json_encode($result, JSON_THROW_ON_ERROR), PHP_EOL;
