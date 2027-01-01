<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\AimTrainer;
use App\Service\CompetitiveCardImage;
use App\Service\CompetitiveCards;
use App\Service\HallOfFameImage;
use App\Service\HallOfFameService;
use App\Service\SiteCardImage;
use Cake\Cache\Cache;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;

/**
 * Link preview pictures (og:image) of the pages without their own:
 *   /previews/site     the site card - front page, Live, About, ... (layout default)
 *   /previews/ranking  the All Time Ranking's top 10
 *   /previews/hall_of_fame/<slug>  a Hall of Fame category's top 10 (HallOfFameImage)
 *   /previews/play     the aim trainer's all-time top 10 and this week's leader
 *   /previews/competitive            the Inter Games Elo ladder (CompetitiveCardImage)
 *   /previews/competitive_game/<id>  one Inter Game like a fight result
 * Cached on disk until something on them (or the drawing code) changes.
 */
class PreviewsController extends AppController
{
    public function site(): Response
    {
        $totals = Cache::remember('hero_stats', fn() => [
            'games' => $this->fetchTable('Games')->find()->where(['inaccurate' => false, 'ended_at IS NOT' => null])->count(),
            'players' => $this->fetchTable('Players')->find()->where(['track' => 1])
                ->innerJoinWith('PlayerStatsPerGame')->distinct(['Players.id'])->count(),
            'maps' => $this->fetchTable('Games')->find()->select(['map_id'])->distinct(['map_id'])
                ->where(['inaccurate' => false])->count(),
        ], 'rankings');

        $top = $this->fetchTable('PlayerRatings')->find()
            ->contain(['Players'])
            ->orderBy(['PlayerRatings.rank' => 'ASC'])
            ->limit(3)
            ->all()
            ->map(fn($r) => [(string)$r->player->name, (float)$r->rating, (string)$r->type])
            ->toList();

        $card = [
            'totals' => [
                'games' => number_format((int)$totals['games']),
                'players' => number_format((int)$totals['players']),
                'maps' => number_format((int)$totals['maps']),
            ],
            'top' => $top,
        ];

        return $this->picture('site', $card, fn() => (new SiteCardImage())->site($card));
    }

    public function ranking(): Response
    {
        // the All Time Ranking's players (last 12 months, 5,000+ points), by CTF
        // rating as on the page (PlayersController::index), points as tie-break
        $rows = $this->fetchTable('Players')->find()
            ->select([
                'Players.name',
                'points' => 'SUM(PlayerStatsPerGame.total_score)',
                'rating' => 'MAX(r.rating)',
            ])
            ->innerJoinWith('PlayerStatsPerGame.Games', fn($q) => $q->where(['Games.started_at >=' => \App\Service\RankingPeriod::since()]))
            ->leftJoin(['r' => 'player_ratings'], ['r.player_id = Players.id'])
            ->where(['Players.track' => 1, 'Players.cheater' => false])
            ->groupBy(['Players.id', 'Players.name'])
            // active players only (a game in the last Activity::ACTIVE_DAYS), as on the page
            ->having(['SUM(PlayerStatsPerGame.total_score) >=' => 5000, 'MAX(Games.started_at) >=' => \App\Utility\Activity::since()])
            ->orderBy(['rating IS NULL' => 'ASC', 'rating' => 'DESC', 'points' => 'DESC'])
            ->limit(10)
            ->disableHydration()
            ->all()
            ->toList();

        $card = [
            'title' => 'All Time Ranking',
            'subtitle' => 'Top 10 by CTF rating  ·  last 12 months, from 5,000 points',
            'rows' => array_map(fn($r, $i) => [
                $i + 1,
                (string)$r['name'],
                $r['rating'] !== null ? (float)$r['rating'] : null,
                number_format((int)$r['points']),
            ], $rows, array_keys($rows)),
        ];

        return $this->picture('ranking', $card, fn() => (new SiteCardImage())->ranking($card));
    }

    /**
     * A Hall of Fame category's card: its top 10 on the photo of its #1
     * (else a photo picked by the category), the same card the Discord news
     * posts with the player it is about.
     */
    public function hallOfFame(string $slug): Response
    {
        $key = HallOfFameService::keyOf($slug);
        if ($key === null) {
            throw new NotFoundException();
        }
        $list = HallOfFameService::rows((new HallOfFameService())->topLists()[$key] ?? []);
        $photo = !empty($list[0]['picture']) ? WWW_ROOT . 'img/players/' . basename($list[0]['picture']) : null;
        if (!$photo || !is_file($photo)) {
            $all = array_values(array_filter(glob(WWW_ROOT . 'img/players/*.jpg') ?: [], fn($f) => !\App\Service\QrHunt::isHuntAvatar(basename($f))));
            sort($all);
            $photo = $all ? $all[crc32($slug) % count($all)] : null;
        }
        $card = HallOfFameService::card($key, $list, null, [], $photo);

        return $this->picture('hof-' . $slug, $card, fn() => (new HallOfFameImage())->render($card), 'HallOfFameImage');
    }

    /** The aim trainer's card (AimTrainer::card), drawn like the Hall of Fame's */
    public function play(): Response
    {
        $card = (new AimTrainer())->card();

        return $this->picture('play', $card, fn() => (new HallOfFameImage())->render($card), 'HallOfFameImage');
    }

    /** The Inter Games ladder: podium, #4 - #10 and the latest game */
    public function competitive(): Response
    {
        if (!CompetitiveController::isPublic()) {
            throw new NotFoundException();
        }
        $card = CompetitiveCards::ladder();

        return $this->picture('comp-ladder', $card, fn() => (new CompetitiveCardImage())->ladder($card), 'CompetitiveCardImage');
    }

    /** One Inter Game: line-ups, score, Elo changes, the man of the match */
    public function competitiveGame(string $id): Response
    {
        $card = CompetitiveController::isPublic() ? CompetitiveCards::game($id) : null;
        if (!$card) {
            throw new NotFoundException();
        }

        return $this->picture('comp-game-' . preg_replace('/[^a-z0-9-]/i', '', $id), $card,
            fn() => (new CompetitiveCardImage())->game($card), 'CompetitiveCardImage');
    }

    /** One player's Inter Games profile (CompetitiveProfile): rank, Elo and its course, record, form */
    public function competitivePlayer(string $token): Response
    {
        $key = CompetitiveController::isPublic() ? \App\Service\CompetitiveProfile::keyOf($token) : null;
        $profile = $key !== null ? (new \App\Service\CompetitiveProfile())->build($key) : null;
        if (!$profile) {
            throw new NotFoundException();
        }
        $card = CompetitiveCards::player($profile);

        return $this->picture('comp-player-' . md5($key), $card, fn() => (new CompetitiveCardImage())->player($card), 'CompetitiveCardImage');
    }

    /**
     * Serve a cached picture, drawing it when its content or the drawing
     * code changed.
     */
    private function picture(string $name, array $card, callable $draw, string $drawer = 'SiteCardImage'): Response
    {
        $dir = CACHE . 'cards' . DS;
        $file = $dir . $name . '-' . md5((string)json_encode($card) . filemtime(ROOT . '/src/Service/' . $drawer . '.php')) . '.jpg';
        if (!is_file($file)) {
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            foreach (glob($dir . $name . '-*.jpg') ?: [] as $old) {
                @unlink($old);
            }
            file_put_contents($file, $draw());
        }

        return $this->response
            ->withType('jpg')
            ->withHeader('Cache-Control', 'public, max-age=3600')
            ->withFile($file);
    }
}
