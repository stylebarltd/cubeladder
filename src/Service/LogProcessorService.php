<?php
namespace App\Service;

use Cake\Chronos\ChronosDate;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\TableRegistry;
use RuntimeException;
use App\Service\AcLogParser;

class LogProcessorService
{
    use LocatorAwareTrait;

    private $LogOffsets;
    /** Parser of the file being processed (set per file in processLocalFile) */
    private ?AcLogParser $acLogParser = null;

    public function __construct()
    {
        $this->LogOffsets = TableRegistry::getTableLocator()->get('LogOffsets');

    }

    /**
    /**
     * Entry point
     */
    public function processStream(string $server, string $fileIdentifier, ?string $localFilePath): void
    {

        [$safeOffset, $inode, $linesParsed, $filesize, $result] =
            $this->processLocalFile($server, $fileIdentifier, $localFilePath);

       // echo "# ✔ Parsed {$linesParsed} lines, safe offset={$lastSafeOffset}" . PHP_EOL;
        echo "# Lines: " . ($result['lines'] ?? 0) . PHP_EOL;
        echo "# Games parsed: " . ($result['gamesParsed'] ?? 0) . PHP_EOL;
        echo "# Events parsed: " . ($result['eventsParsed'] ?? 0) . PHP_EOL;
        echo "# Stats parsed: " . ($result['statsParsed'] ?? 0) . PHP_EOL;
        echo "# Players parsed: " . count($result['players'] ?? []) . PHP_EOL;
        echo "### END " . date('Y-m-d H:i:s') . " ###";

        if (!is_int($safeOffset)) {
            throw new RuntimeException('Invalid offset calculated');
        }

        $meaningfulLines =
            ($result['lines'] ?? 0)
            + ($result['gamesParsed'] ?? 0)
            + ($result['eventsParsed'] ?? 0);

        if ($meaningfulLines > 0) {
            $this->saveOffset($server, $fileIdentifier, $safeOffset, $inode);
        } else {
            echo "⚠ Parser ignored all new lines → offset NOT advanced\n";

            // Optional: very slow recovery rewind
            $offsetRow = $this->getOffsetRow($server, $fileIdentifier);
            if ($offsetRow && $filesize > $offsetRow->last_offset) {
                $this->saveOffset(
                    $server,
                    $fileIdentifier,
                    max(0, $offsetRow->last_offset - 1024 * 1024),
                    $inode
                );
            }
        }

        // Cleanup only if games were parsed
        if (($result['gamesParsed'] ?? 0) > 0) {
            $gamesTable = $this->fetchTable('Games');

            $games = $gamesTable->find()
                ->where([
                    'ended_at IS NULL',
                    //'started_at <' => new \DateTime('-40 minutes'),
                ]);

            // running games are parsed again (with a new id) on the next run: drop what
            // hangs on them too (their chat moves to the new id, see AcLogParser)
            $conn = $gamesTable->getConnection();
            foreach ($games as $game) {
                foreach (['kill_pairs', 'player_stats_per_game', 'player_game_ratings', 'game_timelines'] as $table) {
                    $conn->execute("DELETE FROM $table WHERE game_id = ?", [$game->id]);
                }
                $gamesTable->delete($game);
            }
        }
    }


    /**
     * Parse and resume a local file
     */
    private function processLocalFile(string $server, string $fileIdentifier, string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException("File not readable: $path");
        }

        $fp = fopen($path, 'r');
        if (!$fp) {
            throw new RuntimeException("Cannot open file: $path");
        }

        $stat     = fstat($fp);
        $inode    = $stat['ino'];
        $filesize = $stat['size'];

        $offsetRow   = $this->getOffsetRow($server, $fileIdentifier);
        $startOffset = 0;

        if ($offsetRow && $offsetRow->inode === $inode && $filesize >= $offsetRow->last_offset) {
            // normal resume with safety rewind
            //$startOffset = max(0, $offsetRow->last_offset - 8192);
            $startOffset = max(0, $offsetRow->last_offset - 10 * 1024 * 1024);

        }

        fseek($fp, $startOffset);
        echo "# ➡ Starting parse at byte {$startOffset}\n";

        // DISCARD PARTIAL LINE IF RESUMING
        if ($startOffset > 0) {
            fgets($fp);
        }

        $lastSafeOffset = ftell($fp);
        $linesParsed    = 0;

        $date = $this->dateFromLogFilename($fileIdentifier);
        $baseYear = (int)$date->format('Y');
        $baseMonth = (int)$date->format('n');
        // a resumed file: the year and month the log is in at the start offset, not at its first line
        if ($startOffset > 0) {
            [$baseYear, $baseMonth] = self::yearStateAt($fp, $lastSafeOffset, $baseYear, $baseMonth);
        }
        $this->acLogParser = new AcLogParser($baseYear, $baseMonth);
        $this->acLogParser->setServerName($server);

        while (($line = fgets($fp)) !== false) {

            $line = rtrim($line, "\r\n");

            $this->acLogParser->parseLine($line);

            $lastSafeOffset = ftell($fp);
            $linesParsed++;
        }

        fclose($fp);

        $this->acLogParser->flush(); // only flushStats()

        $result = $this->acLogParser->getResult();

        return [$lastSafeOffset, $inode, $linesParsed, $filesize, $result];

    }

    /**
     * The year and month a log is in at a byte offset. Its lines carry no year and the file
     * name only dates its first line, so a parse that resumes in the middle has to know how
     * many times the year changed before that point: one line is read every 64 KB from the
     * start and the changes are counted the way the parser does (AcLogParser::yearStep).
     * The file position is left where it was.
     *
     * @param resource $fp
     * @return array{0: int, 1: int} year, month
     */
    public static function yearStateAt($fp, int $offset, int $year, int $month): array
    {
        static $months = ['Jan' => 1, 'Feb' => 2, 'Mar' => 3, 'Apr' => 4, 'May' => 5, 'Jun' => 6,
            'Jul' => 7, 'Aug' => 8, 'Sep' => 9, 'Oct' => 10, 'Nov' => 11, 'Dec' => 12];
        $back = ftell($fp);
        for ($pos = 0; $pos < $offset; $pos += 65536) {
            fseek($fp, $pos);
            if ($pos > 0) {
                fgets($fp); // the rest of a cut line
            }
            // the first line with a timestamp from here (a few may have none)
            for ($try = 0; $try < 20 && ftell($fp) < $offset && ($line = fgets($fp)) !== false; $try++) {
                if (preg_match('/^([A-Z][a-z]{2})\s+\d{1,2}\s+\d{2}:\d{2}:\d{2}/', $line, $m) && isset($months[$m[1]])) {
                    $year += AcLogParser::yearStep($month, $months[$m[1]]);
                    $month = $months[$m[1]];
                    break;
                }
            }
        }
        fseek($fp, $back);

        return [$year, $month];
    }

    /**
     * Get previously saved offset
     */

    private function getOffsetRow(string $server, string $path)
    {
        return $this->LogOffsets
            ->find()
            ->where([
                'server_name' => $server,
                'log_path'    => $this->offsetKey($path),
            ])
            ->first();
    }


    /**
     * Save offset + inode
     */
    private function saveOffset(string $server, string $fileIdentifier, int $offset, int $inode): void
    {
        $row = $this->getOffsetRow($server, $fileIdentifier);

        if (!$row) {

            $this->LogOffsets->deleteAll([
                'server_name' => $server,
                'log_path !=' => $this->offsetKey($fileIdentifier),
            ]);


            // First time seeing this file
            $row = $this->LogOffsets->newEntity([
                'server_name' => $server,
                'log_path'    => $this->offsetKey($fileIdentifier),
                'last_offset' => $offset,
                'inode'       => $inode,
            ]);

            echo "# New log file detected. Starting fresh.\n";

        } else {

            // 🔥 LOG ROTATION DETECTED
            if ((int)$row->inode !== $inode) {
                echo "# Log rotation detected. Resetting offset.\n";

                $row->last_offset = 0;
                $row->inode       = $inode;
            }

            $row->last_offset = $offset;
        }

        if (!$this->LogOffsets->save($row)) {
            throw new RuntimeException(
                "Failed saving log offset: " . json_encode($row->getErrors())
            );
        }

        echo "# Saved byte_offset={$row->last_offset}, inode={$inode}\n";
    }

    private function offsetKey(string $fileIdentifier): string
    {
        return $fileIdentifier;
    }

    public static function dateFromLogFilename(string $filename): ?ChronosDate
    {
        if (!preg_match('/_(\d{8})_/', $filename, $m)) {
            return null;
        }

        return ChronosDate::createFromFormat('Ymd', $m[1]) ?: null;
    }
}
