<?php

declare(strict_types=1);

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\DocumentTemplates\Models\DocumentTemplate;
use Modules\DocumentTemplates\Models\DocumentTemplateAdjuster;
use Modules\TaxDocuments\Support\W9Template;
use Shared\Infrastructure\Pdf\DompdfHtmlPdfAdapter;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('r2_private');
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::query()->where('name', 'ADMIN')->firstOrFail());
});

/** A minimal page in the shape a "pdf2html" converter writes. */
function fixedLayoutPage(): string
{
    return '<!DOCTYPE html><html><head><style>.c1{font-family:Arial, Helvetica;font-size:12px;}'
        .'@page{size:816px 1056px;margin:0}</style><style>#p0{width:816px;height:1056px}</style></head><body>'
        .'<div class="page" id="p0">'
        .'<img class="im" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==" style="z-index:1;width:100px;height:20px;transform:matrix(1,0,0,1,38,27)" alt="">'
        .'<svg class="vec" style="z-index:2;left:10px;top:20px;overflow:hidden" width="50" height="2" viewBox="10 20 50 2"><path d="M10 21H60" stroke="#000000" stroke-width="1"/></svg>'
        .'<div class="c1 t" style="z-index:3;transform:matrix(1,0,0,1,340.65,96.98)">Owner: ${client_names}</div>'
        .'</div></body></html>';
}

/** An SVG that reaches for a file, to be passed off under another type. */
function reachingSvg(): string
{
    return base64_encode('<svg xmlns="http://www.w3.org/2000/svg"><image href="file:///etc/passwd"/></svg>');
}

/** A WOFF header for `$tables` tables, followed by the given directory and data. */
function brokenWoff(int $tables, string $rest): string
{
    return base64_encode('wOFF'.pack('NNn', 0x00010000, 64, $tables).str_repeat("\0", 30).$rest);
}

function htmlUpload(string $body): UploadedFile
{
    return UploadedFile::fake()->createWithContent('Agreement.html', '<!DOCTYPE html><html><body>'.$body.'</body></html>');
}

function uploadCompanyHtml(User $actor, UploadedFile $file)
{
    return test()->actingAs($actor)->post(
        '/api/document-templates',
        ['template_name' => 'Agreement', 'template_type' => 'Agreement', 'file' => $file],
        ['Accept' => 'application/json'],
    );
}

it('takes the page size only from a fixed-layout export, never from typed text', function (): void {
    $pdf = new DompdfHtmlPdfAdapter;
    $typed = $pdf->render('<!DOCTYPE html><html><body><p>#p0{width:1px;height:1px</p></body></html>');
    $fixed = $pdf->render(str_replace('width:816px;height:1056px', 'width:400px;height:600px', fixedLayoutPage()));

    // US Letter in points, then the export's own 400x600 pixels.
    expect($typed)->toContain('/MediaBox [0.000 0.000 612.000 792.000]')
        ->and($fixed)->toContain('/MediaBox [0.000 0.000 300.000 450.000]');
});

it('accepts a self-contained page', function (): void {
    $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
    $font = base64_encode("wOFF\0\1\0\0");

    uploadCompanyHtml($this->admin, htmlUpload(
        "<style>@font-face{font-family:\"f1\";src:url(data:font/woff;base64,{$font}) format(\"woff\")}</style>"
        .'<a href="#top">online terms</a>'
        ."<img src=\"data:image/png;base64,{$png}\" alt=\"onerror=1 > http://example.com\">"
        ."<div style=\"background-image:url('data:image/png;base64,{$png}')\">\${client_names}</div>"
        .'<svg viewBox="0 0 9 9"><defs><clipPath id="c"><rect width="9" height="9"/></clipPath></defs>'
        .'<g clip-path="url(#c)"><path d="M0 0H9" stroke="#000"/></g></svg>',
    ))
        ->assertCreated()
        ->assertJsonPath('data.file_extension', 'html');
});

it('accepts what the converter writes', function (): void {
    $file = UploadedFile::fake()->createWithContent('Form.html', app(W9Template::class)->bundled());

    uploadCompanyHtml($this->admin, $file)->assertCreated();
});

it('rejects a page that runs or loads anything', function (string $body): void {
    uploadCompanyHtml($this->admin, htmlUpload($body))->assertStatus(422)->assertJsonValidationErrors('file');

    expect(Storage::disk('r2_private')->allFiles())->toBe([]);
})->with([
    'script' => ['<script>alert(1)</script>'],
    'event handler' => ['<img src="data:," onerror="alert(1)">'],
    'svg handler' => ['<svg/onload=alert(1)>'],
    'remote image' => ['<img src="http://169.254.169.254/latest/meta-data">'],
    'local file' => ['<img src="file:///etc/passwd">'],
    'relative file' => ['<img src="../.env">'],
    'css url' => ['<div style="background:url(https://example.com/x.png)">'],
    'css import' => ['<style>@import "https://example.com/x.css";</style>'],
    'embedded frame' => ['<iframe src="data:text/html,hi"></iframe>'],
    'php' => ['<?php system("id");'],
    'handler after a quoted ">"' => ['<img alt=">" src="data:," onerror="alert(1)">'],
    'handler behind noscript' => ['<noscript><p title="</noscript><img src=x onerror=alert(1)>"></p></noscript>'],
    'space before a local file' => ['<img src=" file:///etc/passwd">'],
    'space before a link' => ['<a href=" https://example.com">x</a>'],
    'space inside a css url' => ['<div style="background:url(\' https://example.com/x.png\')">x</div>'],
    'escaped css url' => ['<style>body{background:u\\72l(https://example.com/x.png)}</style>'],
    'css image set' => ['<div style=\'background:image-set("https://example.com/x.png" 1x)\'>x</div>'],
    'svg paint server elsewhere' => ['<svg><rect fill="url(https://example.com/x.svg#a)"/></svg>'],
    'svg picture' => ['<img src="data:image/svg+xml;base64,'.reachingSvg().'">'],
    'svg passed off as png' => ['<img src="data:image/png;base64,'.reachingSvg().'">'],
    'svg passed off as a font' => ['<div style="background:url(data:font/woff;base64,'.reachingSvg().')">x</div>'],
    'source set' => ['<img srcset="https://example.com/x.png 1x">'],
    'refresh' => ['<meta http-equiv="&#114;efresh" content="0;url=#x">'],
    'other charset' => ['<meta charset="iso-2022-jp">'],
    'unlisted element' => ['<video autoplay></video>'],
    'too dense to parse' => [str_repeat('<br>', 100_001)],
]);

it('leaves a broken embedded font alone', function (string $font): void {
    $page = str_replace(
        '.c1{font-family:Arial, Helvetica;',
        '@font-face{font-family:"f1";src:url(data:font/woff;base64,'.$font.')}.c1{font-family:"f1";',
        fixedLayoutPage(),
    );

    // Handed on as it came, not rebuilt from the sizes it claims.
    expect(strlen(app(DompdfHtmlPdfAdapter::class)->prepare($page)))->toBeLessThan(10_000);
})->with([
    'a table far larger than the file' => fn (): string => brokenWoff(1, 'glyf'.pack('NNNN', 64, 4, 0x04000000, 0).'abcd'),
    'a directory cut short' => fn (): string => brokenWoff(5, ''),
]);

it('renders the template as a PDF and audits it without the values', function (): void {
    $uuid = uploadCompanyHtml($this->admin, htmlUpload('<p>${client_names}</p>'))->json('data.uuid');

    $response = $this->postJson("/api/document-templates/{$uuid}/pdf", ['variables' => ['client_names' => 'Maria Secret']])
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline; filename="agreement.pdf"');

    expect($response->getContent())->toStartWith('%PDF');

    // Signed in again on the web guard: the API request left sanctum as the default guard.
    $this->actingAs($this->admin, 'web')->get("/document-templates/{$uuid}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $entries = Activity::query()->where('event', 'document_template.rendered')->get();
    expect($entries)->toHaveCount(2)
        ->and($entries->pluck('properties')->toJson())->not->toContain('Maria Secret');
});

/** A flat picture: tiny as a file whatever its dimensions. */
function pictureValue(int $width, int $height, string $format = 'png'): string
{
    $image = imagecreatetruecolor($width, $height);
    ob_start();
    $format === 'png' ? imagepng($image) : imagejpeg($image);

    return "data:image/{$format};base64,".base64_encode((string) ob_get_clean());
}

it('fills text and pictures up to the limits', function (): void {
    $uuid = uploadCompanyHtml($this->admin, htmlUpload('<p>${a}${b}${c}</p>'))->json('data.uuid');

    $this->postJson("/api/document-templates/{$uuid}/pdf", ['variables' => [
        'a' => str_repeat('é', 2000),
        'b' => pictureValue(2000, 1000),
        'c' => pictureValue(2000, 1000, 'jpeg'),
    ]])->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

it('refuses values that are too big or not what they claim', function (array $variables): void {
    $uuid = uploadCompanyHtml($this->admin, htmlUpload('<p>${a}</p>'))->json('data.uuid');

    $this->postJson("/api/document-templates/{$uuid}/pdf", ['variables' => $variables])->assertStatus(422);

    expect(Activity::query()->where('event', 'document_template.rendered')->exists())->toBeFalse();
})->with([
    'long text' => fn (): array => ['a' => str_repeat('x', 2001)],
    'one huge picture' => fn (): array => ['a' => pictureValue(4000, 4000)],
    'pictures too large together' => fn (): array => ['a' => pictureValue(2000, 1100), 'b' => pictureValue(2000, 1100, 'jpeg')],
    'svg sent as a png' => fn (): array => ['a' => 'data:image/png;base64,'.reachingSvg()],
    'text sent as a picture' => fn (): array => ['a' => 'data:image/png;base64,'.base64_encode('not a picture')],
    'not text' => fn (): array => ['a' => ['nested']],
    'too many' => fn (): array => array_fill_keys(array_map(fn (int $i): string => "v{$i}", range(1, 101)), 'x'),
]);

it('draws nothing for a picture value that is not a PNG or JPEG', function (): void {
    // The renderer is used outside this route too, so it checks for itself.
    expect(app(DompdfHtmlPdfAdapter::class)->prepare('<p>${a}</p>', ['a' => 'data:image/png;base64,'.reachingSvg()]))
        ->toBe('<p></p>');
});

it('refuses to render what is not HTML', function (): void {
    $row = DocumentTemplate::factory()->create();

    $this->actingAs($this->admin)->getJson("/api/document-templates/{$row->uuid}/pdf")
        ->assertStatus(422)
        ->assertJsonValidationErrors('file');
});

it('keeps another adjuster\'s PDF closed', function (): void {
    $adjuster = User::factory()->create();
    $adjuster->assignRole(Role::query()->where('name', 'PUBLIC_ADJUSTER')->firstOrFail());
    $theirs = DocumentTemplateAdjuster::factory()->create();

    $this->actingAs($adjuster)->postJson("/api/document-template-adjusters/{$theirs->uuid}/pdf", [])->assertForbidden();
    $this->actingAs(User::factory()->create())->getJson("/api/document-template-adjusters/{$theirs->uuid}/pdf")->assertForbidden();
});

it('fills, escapes and blanks the variables', function (): void {
    $html = app(DompdfHtmlPdfAdapter::class)->prepare(
        '<p>${client_names}|${missing}|${signature_image}|${customer_signature_0}</p>',
        [
            'client_names' => '<img src=x> & co',
            'signature_image' => 'data:image/png;base64,iVBORw0KGgo=',
            'customer_signature_0' => 'data:text/html;base64,PHNjcmlwdD4=',
        ],
    );

    expect($html)->toBe(
        '<p>&lt;img src=x&gt; &amp; co||<img src="data:image/png;base64,iVBORw0KGgo=" style="position:relative;top:-16px;height:28px">'
        .'|data:text/html;base64,PHNjcmlwdD4=</p>',
    );
});

it('rebuilds a fixed-layout page without transforms or inline SVG', function (): void {
    $renderer = app(DompdfHtmlPdfAdapter::class);
    $html = $renderer->prepare(fixedLayoutPage(), ['client_names' => 'Maria']);

    expect($html)->toContain('<div class="c1 t" style="left:340.65px;top:96.98px;">Owner: <span class="value">Maria</span></div>')
        ->toContain('style="left:38px;top:27px;width:100px;height:20px"')
        ->toContain('data:image/svg+xml;base64,')
        ->not->toContain('transform:')
        ->not->toContain('<svg')
        ->and($renderer->render(fixedLayoutPage()))->toStartWith('%PDF');
});

it('wraps a boxed run and prints nothing for an empty one', function (): void {
    $page = str_replace(
        'transform:matrix(1,0,0,1,340.65,96.98)">Owner: ${client_names}',
        'transform:matrix(1,0,0,1,40,373)" data-width="735">${actions_taken}',
        fixedLayoutPage(),
    );
    $renderer = app(DompdfHtmlPdfAdapter::class);

    expect($renderer->prepare($page, ['actions_taken' => 'Water extraction']))
        ->toContain('width:735px;white-space:pre-wrap;line-height:1.2;')
        ->toContain('<span class="value">Water extraction</span>')
        ->and($renderer->prepare($page))->not->toContain('${');
});

it('keeps a side label turned', function (): void {
    $page = str_replace('matrix(1,0,0,1,340.65,96.98)', 'matrix(0,-1,1,0,47.44,324.25)', fixedLayoutPage());

    expect(app(DompdfHtmlPdfAdapter::class)->prepare($page))
        ->toContain('left:47.44px;top:324.25px;transform:rotate(-90deg);transform-origin:0 0;');
});
