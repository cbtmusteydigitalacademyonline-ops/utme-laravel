<?php

namespace App\Http\Controllers;

use App\Services\BillingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OfflineController extends Controller
{
    private const PER_SUBJECT = 60;     // most questions saved per subject
    private const MAX_SUBJECTS = 5;
    private const VALID_DAYS = 30;      // a download stops working offline after this long (or when Premium ends)
    private const MAX_ANSWERS = 300;    // per uploaded exam
    private const MAX_ATTEMPTS = 20;    // per upload request

    // GET /api/offline/pack?subjects[]=Mathematics&subjects[]=Physics   (Premium only)
    // Sends the questions WITH answers and explanations, so the phone can mark them with no internet.
    public function pack(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!BillingService::isPremium($user)) {
            return response()->json(['error' => 'Offline practice is for Premium students. Open the Premium tab to upgrade.', 'code' => 'premium'], 402);
        }

        $names = array_values(array_unique(array_map('strval', (array) $request->query('subjects', []))));
        if (count($names) < 1 || count($names) > self::MAX_SUBJECTS) {
            return response()->json(['error' => 'Choose 1 to ' . self::MAX_SUBJECTS . ' subjects to download'], 400);
        }

        $packs = [];
        foreach ($names as $name) {
            $rows = DB::table('questions as q')
                ->join('subjects as s', 's.id', '=', 'q.subject_id')
                ->where('s.name', $name)
                ->inRandomOrder()
                ->limit(self::PER_SUBJECT)
                ->get(['q.id', 'q.text', 'q.options', 'q.answer', 'q.explanation']);
            if ($rows->isEmpty()) {
                return response()->json(['error' => "No questions for {$name} yet"], 400);
            }
            $packs[$name] = $rows->map(fn ($q) => [
                'id' => (int) $q->id,
                'text' => $q->text,
                'options' => json_decode($q->options, true),
                'answer' => (int) $q->answer,
                'explanation' => $q->explanation,
            ])->values()->all();
        }

        $now = (int) round(microtime(true) * 1000);
        $until = $now + self::VALID_DAYS * 86400 * 1000;
        if ($user->premium_until) {
            $until = min($until, $user->premium_until->getTimestamp() * 1000);
        }

        return response()->json([
            'userId' => $user->id,
            'downloadedAt' => $now,
            'validUntil' => $until,
            'packs' => $packs,
        ]);
    }

    // POST /api/offline/sync  { attempts: [{ clientId, startedAt, finishedAt, durationSec, answers: [{questionId, selected}] }] }
    // Offline exams are marked again here against the real answers, so a phone cannot send a made-up score.
    public function sync(Request $request): JsonResponse
    {
        $uid = $request->user()->id;
        $out = [];
        foreach (array_slice((array) $request->input('attempts', []), 0, self::MAX_ATTEMPTS) as $a) {
            $out[] = $this->saveAttempt($uid, (array) $a);
        }
        return response()->json(['synced' => $out]);
    }

    /**
     * Turns one uploaded attempt into rows ready to save, scored against the server's own answer key.
     * $key = [questionId => ['answer' => int, 'subject' => string]]. Returns null when the attempt is unusable.
     */
    public static function prepare(array $a, array $key, int $now): ?array
    {
        $started = (int) ($a['startedAt'] ?? 0);
        $rows = [];
        $seen = [];
        foreach (array_slice((array) ($a['answers'] ?? []), 0, self::MAX_ANSWERS) as $r) {
            $r = (array) $r;
            $qid = (int) ($r['questionId'] ?? 0);
            if (!isset($key[$qid]) || isset($seen[$qid])) continue;
            $seen[$qid] = true;
            $sel = $r['selected'] ?? null;
            $sel = ($sel === null || $sel === '') ? null : (int) $sel;
            if ($sel !== null && ($sel < 0 || $sel > 3)) $sel = null;
            $rows[] = ['question_id' => $qid, 'selected' => $sel];
        }
        if (!$rows || $started < 1000000000000 || $started > $now + 60000) return null;

        $score = 0;
        $subjects = [];
        foreach ($rows as $r) {
            $k = $key[$r['question_id']];
            if ($r['selected'] !== null && $r['selected'] === (int) $k['answer']) $score++;
            $subjects[$k['subject']] = true;
        }
        $finished = (int) ($a['finishedAt'] ?? 0);

        return [
            'started' => $started,
            'finished' => min($now, max($started, $finished ?: $now)),
            'duration' => max(60, min(21600, (int) ($a['durationSec'] ?? 0))),
            'rows' => $rows,
            'score' => $score,
            'subjects' => array_keys($subjects),
        ];
    }

    private function saveAttempt(int $uid, array $a): array
    {
        $clientId = substr((string) ($a['clientId'] ?? ''), 0, 64);
        $now = (int) round(microtime(true) * 1000);

        $ids = array_values(array_unique(array_map(
            fn ($r) => (int) (((array) $r)['questionId'] ?? 0),
            array_slice((array) ($a['answers'] ?? []), 0, self::MAX_ANSWERS)
        )));
        $key = [];
        $found = DB::table('questions as q')->join('subjects as s', 's.id', '=', 'q.subject_id')
            ->whereIn('q.id', $ids)->get(['q.id', 'q.answer', 's.name as subject']);
        foreach ($found as $q) {
            $key[(int) $q->id] = ['answer' => (int) $q->answer, 'subject' => $q->subject];
        }

        $p = self::prepare($a, $key, $now);
        if (!$p) return ['clientId' => $clientId, 'error' => 'invalid'];   // the phone drops this one; retrying will not help

        // the same exam sent twice (for example after a dropped connection) is saved once
        $dup = DB::table('exams')->where('user_id', $uid)->where('started_at', $p['started'])->first();
        if ($dup) return ['clientId' => $clientId, 'examId' => $dup->id, 'score' => (int) $dup->score, 'total' => (int) $dup->total];

        $save = function (string $mode) use ($uid, $p) {
            return DB::transaction(function () use ($uid, $p, $mode) {
                $id = DB::table('exams')->insertGetId([
                    'user_id' => $uid,
                    'subjects' => json_encode($p['subjects']),
                    'started_at' => $p['started'],
                    'submitted_at' => $p['finished'],
                    'duration_sec' => $p['duration'],
                    'total' => count($p['rows']),
                    'score' => $p['score'],
                    'mode' => $mode,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                foreach ($p['rows'] as $i => $r) {
                    DB::table('exam_questions')->insert(['exam_id' => $id, 'question_id' => $r['question_id'], 'position' => $i, 'selected' => $r['selected']]);
                }
                return $id;
            });
        };

        try {
            $id = $save('offline');        // kept off the leaderboard, which only counts mode "exam"
        } catch (\Throwable $e) {
            try { $id = $save('study'); } catch (\Throwable $e2) { return ['clientId' => $clientId, 'retry' => true]; }
        }

        return ['clientId' => $clientId, 'examId' => $id, 'score' => $p['score'], 'total' => count($p['rows'])];
    }
}
