<?php

declare(strict_types=1);

namespace App\Providers;

use Anthropic\Client as AnthropicClient;
use App\Application\Ports\ChapterIllustrator;
use App\Application\Ports\ChapterRepository;
use App\Application\Ports\ChapterWritingQueue;
use App\Application\Ports\Clock;
use App\Application\Ports\EventPublisher;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\IllustrationQueue;
use App\Application\Ports\IllustrationStore;
use App\Application\Ports\NotificationReader;
use App\Application\Ports\PaymentGateway;
use App\Application\Ports\PaymentLedger;
use App\Application\Ports\PaymentRequestRepository;
use App\Application\Ports\ServiceHealth;
use App\Application\Ports\ShowRepository;
use App\Application\Ports\StoryWriter;
use App\Application\Ports\UnitOfWork;
use App\Application\Ports\WebhookInbox;
use App\Application\Ports\WishModerator;
use App\Application\UseCases\GetShowView;
use App\Application\UseCases\HandlePaymentNotification;
use App\Application\UseCases\ReconcilePayments;
use App\Application\UseCases\RequestVote;
use App\Domain\PaymentRequest;
use App\Infrastructure\Events\LaravelEventPublisher;
use App\Infrastructure\Illustration\FileIllustrationStore;
use App\Infrastructure\Illustration\MuseChapterIllustrator;
use App\Infrastructure\Illustration\ScriptedChapterIllustrator;
use App\Infrastructure\Persistence\DbChapterRepository;
use App\Infrastructure\Persistence\DbPaymentLedger;
use App\Infrastructure\Persistence\DbPaymentRequestRepository;
use App\Infrastructure\Persistence\DbShowRepository;
use App\Infrastructure\Persistence\DbUnitOfWork;
use App\Infrastructure\Persistence\DbWebhookInbox;
use App\Infrastructure\Pey\HttpWebhookDelivery;
use App\Infrastructure\Pey\ObservedPaymentGateway;
use App\Infrastructure\Pey\PeyHttpGateway;
use App\Infrastructure\Pey\PeyNotificationReader;
use App\Infrastructure\Pey\PeySimulator;
use App\Infrastructure\Pey\StandardWebhooks;
use App\Infrastructure\Pey\WebhookDelivery;
use App\Infrastructure\Queue\LaravelChapterWritingQueue;
use App\Infrastructure\Queue\LaravelIllustrationQueue;
use App\Infrastructure\Queue\NullIllustrationQueue;
use App\Infrastructure\Story\ClaudeStoryWriter;
use App\Infrastructure\Story\FallbackStoryWriter;
use App\Infrastructure\Story\MuseStoryWriter;
use App\Infrastructure\Story\ScriptedStoryWriter;
use App\Infrastructure\System\CacheServiceHealth;
use App\Infrastructure\System\SystemClock;
use App\Infrastructure\System\UlidGenerator;
use App\Infrastructure\Wishes\FallbackWishModerator;
use App\Infrastructure\Wishes\MuseWishModerator;
use App\Infrastructure\Wishes\ScriptedWishModerator;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Raíz de composición: aquí, y solo aquí, se decide qué adaptador implementa cada puerto.
 * El dominio y la aplicación no saben si corren con Pey real, simulador, Muse, Claude o guion.
 */
final class TelonServiceProvider extends ServiceProvider
{
    /** Secreto SOLO para el simulador en desarrollo y pruebas (no protege dinero real). */
    public const string DEV_WEBHOOK_SECRET = 'whsec_dGVsb24tc2ltdWxhZG9yLXNvbG8tZGVzYXJyb2xsbw==';

    /**
     * El limitador vive aquí y NO en el callback `then:` de las rutas: con `php artisan optimize`
     * (la imagen de producción) las rutas salen de caché y ese callback no corre. Ahí estaba
     * definido antes y en producción cada voto respondía 500 (lo encontró la prueba de carga).
     */
    /**
     * Límites al pedir un cobro (ADR 0019):
     * - por IP (alto: en un foro muchos celulares comparten red);
     * - encargos por IP (cada uno es una llamada a Muse);
     * - notificaciones al MISMO celular: nadie puede inundar de cobros el teléfono de otra persona.
     *   La llave es un HMAC del número: no queda el número en la caché.
     *
     * @return list<Limit>
     */
    public static function voteLimits(Request $request): array
    {
        $ip = (string) $request->ip();
        $limits = [Limit::perMinute(max(1, (int) config('telon.vote_rate_per_minute')))->by("votes:{$ip}")];
        if (trim((string) $request->input('wish')) !== '') {
            $limits[] = Limit::perMinute(max(1, (int) config('telon.wishes.rate_per_minute')))->by("wishes:{$ip}");
        }
        $digits = substr((string) preg_replace('/\D+/', '', (string) $request->input('phone')), -10);
        if ($request->input('channel') === 'push' && strlen($digits) === 10) {
            $key = hash_hmac('sha256', $digits, (string) config('app.key'));
            $limits[] = Limit::perMinutes(10, max(1, (int) config('telon.push_per_phone_per_10_minutes')))
                ->by("phone:{$key}")
                ->response(fn () => response()->json(
                    ['error' => 'Ya enviamos varios cobros a ese celular. Espera unos minutos o paga con el QR.'],
                    429,
                ));
        }

        return $limits;
    }

    public function boot(): void
    {
        // Un celular no puede emitir cobros sin fin; la pantalla grande reutiliza sus QR.
        RateLimiter::for('votes', fn (Request $request): array => self::voteLimits($request));
    }

    public function register(): void
    {
        $this->app->singleton(Clock::class, SystemClock::class);
        $this->app->singleton(IdGenerator::class, UlidGenerator::class);
        $this->app->bind(ConnectionInterface::class, fn (Application $app) => $app->make('db')->connection());

        $this->app->bind(ShowRepository::class, DbShowRepository::class);
        $this->app->bind(ChapterRepository::class, DbChapterRepository::class);
        $this->app->bind(PaymentRequestRepository::class, DbPaymentRequestRepository::class);
        $this->app->bind(PaymentLedger::class, DbPaymentLedger::class);
        $this->app->bind(WebhookInbox::class, DbWebhookInbox::class);
        $this->app->bind(UnitOfWork::class, DbUnitOfWork::class);
        $this->app->bind(EventPublisher::class, LaravelEventPublisher::class);
        $this->app->bind(ChapterWritingQueue::class, LaravelChapterWritingQueue::class);

        $this->app->singleton(StandardWebhooks::class, fn () => new StandardWebhooks(
            self::webhookSecret(),
            (int) config('telon.pey.webhook_tolerance_seconds'),
        ));
        $this->app->bind(NotificationReader::class, PeyNotificationReader::class);
        $this->app->bind(WebhookDelivery::class, fn (Application $app) => new HttpWebhookDelivery(
            $app->make(Http::class),
            rtrim((string) config('app.url'), '/').'/webhooks/pey',
        ));
        $this->app->singleton(ServiceHealth::class, CacheServiceHealth::class);
        $this->app->bind(PaymentGateway::class, fn (Application $app) => new ObservedPaymentGateway(
            self::isLive()
                ? new PeyHttpGateway(
                    $app->make(Http::class),
                    (string) config('telon.pey.base_url'),
                    (string) config('telon.pey.api_key'),
                    (int) config('telon.pey.timeout_seconds'),
                )
                : $app->make(PeySimulator::class),
            $app->make(ServiceHealth::class),
        ));

        $this->app->bind(ClaudeStoryWriter::class, fn (Application $app) => new ClaudeStoryWriter(
            $app->make(AnthropicClient::class),
            (string) config('telon.story.model'),
            (string) config('telon.story.effort'),
        ));
        $this->app->bind(IllustrationStore::class, fn () => new FileIllustrationStore((string) config('telon.illustrations.path')));
        $this->app->bind(IllustrationQueue::class, fn (Application $app) => config('telon.illustrations.driver') === 'none'
            ? new NullIllustrationQueue
            : $app->make(LaravelIllustrationQueue::class));
        $this->app->bind(ChapterIllustrator::class, fn (Application $app) => config('telon.illustrations.driver') === 'muse'
            ? new MuseChapterIllustrator(
                $app->make(Http::class),
                (string) config('telon.story.muse.api_key'),
                (string) config('telon.story.muse.base_url'),
                (string) config('telon.illustrations.muse_model'),
                (float) config('telon.illustrations.timeout_seconds'),
            )
            : new ScriptedChapterIllustrator);

        $this->app->bind(MuseStoryWriter::class, fn (Application $app) => new MuseStoryWriter(
            $app->make(Http::class),
            (string) config('telon.story.muse.api_key'),
            (string) config('telon.story.muse.base_url'),
            (string) config('telon.story.muse.model'),
            (string) config('telon.story.muse.reasoning_effort'),
            (float) config('telon.story.timeout_seconds'),
        ));
        $this->app->bind(StoryWriter::class, fn (Application $app) => match (config('telon.story.writer')) {
            'muse' => new FallbackStoryWriter($app->make(MuseStoryWriter::class), new ScriptedStoryWriter, Log::channel(), $app->make(ServiceHealth::class)),
            'claude' => new FallbackStoryWriter($app->make(ClaudeStoryWriter::class), new ScriptedStoryWriter, Log::channel(), $app->make(ServiceHealth::class)),
            default => new ScriptedStoryWriter,
        });
        $this->app->bind(MuseWishModerator::class, fn (Application $app) => new MuseWishModerator(
            $app->make(Http::class),
            (string) config('telon.story.muse.api_key'),
            (string) config('telon.story.muse.base_url'),
            (string) config('telon.story.muse.model'),
            (float) config('telon.wishes.timeout_seconds'),
        ));
        $this->app->bind(WishModerator::class, fn (Application $app) => match (config('telon.wishes.moderator')) {
            'muse' => new FallbackWishModerator($app->make(MuseWishModerator::class), new ScriptedWishModerator, Log::channel(), $app->make(ServiceHealth::class)),
            default => new ScriptedWishModerator,
        });
        $this->app->singleton(AnthropicClient::class, fn () => new AnthropicClient(requestOptions: [
            'transporter' => new GuzzleClient(['timeout' => (float) config('telon.story.timeout_seconds'), 'connect_timeout' => 5]),
            'maxRetries' => 1,
        ]));

        // Escalares de configuración para los casos de uso (binding contextual).
        $this->app->when(RequestVote::class)->needs('$chargeTtlSeconds')->giveConfig('telon.pey.charge_ttl_seconds');
        $this->app->when(RequestVote::class)->needs('$publicUrl')->giveConfig('app.url');
        $this->app->when(RequestVote::class)->needs('$wishPriceMultiplier')->giveConfig('telon.wishes.price_multiplier');
        $this->app->when(RequestVote::class)->needs(WishModerator::class)->give(fn (Application $app) => config('telon.wishes.moderator') === 'none'
            ? null
            : $app->make(WishModerator::class));
        $this->app->when(GetShowView::class)->needs('$wishPriceMultiplier')->giveConfig('telon.wishes.price_multiplier');
        $this->app->when(GetShowView::class)->needs('$wishesEnabled')->give(fn () => config('telon.wishes.moderator') !== 'none');
        $this->app->when(HandlePaymentNotification::class)->needs('$confirmWithProvider')->giveConfig('telon.pey.confirm_with_provider');
        $this->app->when(ReconcilePayments::class)->needs('$graceSeconds')->giveConfig('telon.pey.reconcile_grace_seconds');
        $this->app->when(ReconcilePayments::class)->needs('$onError')->give(fn () => function (PaymentRequest $request, \Throwable $e): void {
            Log::warning('Conciliación falló', ['paymentRequestId' => $request->id, 'error' => $e->getMessage()]);
        });
    }

    public static function isLive(): bool
    {
        return config('telon.pey.mode') === 'live';
    }

    public static function webhookSecret(): string
    {
        $secret = (string) config('telon.pey.webhook_secret');
        if ($secret === '' && self::isLive()) {
            throw new \RuntimeException('PEY_WEBHOOK_SECRET es obligatorio en modo live');
        }

        return $secret === '' ? self::DEV_WEBHOOK_SECRET : $secret;
    }
}
