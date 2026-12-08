<?php

declare(strict_types=1);

namespace App\Infrastructure\Wishes;

use App\Application\Errors\ModerationFailed;
use App\Application\Ports\ServiceHealth;
use App\Application\Ports\WishModerator;
use App\Application\Ports\WishReview;
use App\Domain\Wish;
use Psr\Log\LoggerInterface;

/** Si Muse no responde a tiempo, decide la lista guionada: la persona nunca se queda esperando. */
final readonly class FallbackWishModerator implements WishModerator
{
    public function __construct(
        private WishModerator $primary,
        private WishModerator $fallback,
        private LoggerInterface $logger,
        private ?ServiceHealth $health = null,
    ) {}

    public function review(Wish $wish, string $storyTitle, string $premise): WishReview
    {
        try {
            $review = $this->primary->review($wish, $storyTitle, $premise);
            $this->health?->ok('moderator');

            return $review;
        } catch (ModerationFailed $e) {
            $this->health?->failed('moderator', 'fallback', $e->getMessage());
            $this->logger->warning('Moderador principal falló; decide el guion', ['error' => $e->getMessage()]);
            $review = $this->fallback->review($wish, $storyTitle, $premise);

            return new WishReview($review->approved, $review->reason, 'guion (Muse falló)');
        }
    }
}
