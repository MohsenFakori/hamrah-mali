<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Engagement;

use HamrahMali\Core\Database;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Uuid;

/**
 * موتور مستقل فرم و ارزیابی؛ مصرف‌کنندگان فعلی/آتی: Learning و Notifications.
 * کلید پاسخ صحیح فقط در مسیر مدیریتی خوانده می‌شود و در publicForm حذف می‌شود.
 */
final class EngagementService
{
    private const FORM_TYPES = ['survey', 'quiz', 'assessment', 'feedback'];
    private const QUESTION_TYPES = ['single_choice', 'multiple_choice', 'short_text', 'long_text', 'yes_no', 'rating'];

    public static function listForms(?string $status = null): array
    {
        $sql = "SELECT f.id, f.title, f.description, f.form_type, f.status, f.version,
                       f.is_anonymous_allowed, f.allow_multiple_submissions, f.max_attempts,
                       f.pass_score, f.opens_at, f.closes_at, f.created_at, f.updated_at,
                       (SELECT COUNT(*) FROM engagement_questions q WHERE q.form_id=f.id AND q.status='active') AS questions_count,
                       (SELECT COUNT(*) FROM engagement_submissions s WHERE s.form_id=f.id) AS submissions_count
                FROM engagement_forms f WHERE f.deleted_at IS NULL";
        $params = [];
        if ($status !== null && $status !== '') {
            $sql .= ' AND f.status=?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY f.updated_at DESC';
        $st = Database::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public static function getForm(string $formId, bool $includeAnswers = false): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT * FROM engagement_forms WHERE id=? AND deleted_at IS NULL');
        $st->execute([$formId]);
        $form = $st->fetch();
        if (!$form) throw HttpException::notFound('فرم موردنظر یافت نشد.');

        $st = $pdo->prepare("SELECT * FROM engagement_questions WHERE form_id=? AND status='active' ORDER BY sort_order");
        $st->execute([$formId]);
        $questions = $st->fetchAll();
        foreach ($questions as &$question) {
            $options = $pdo->prepare('SELECT id, label, value, sort_order' . ($includeAnswers ? ', is_correct' : '') . ' FROM engagement_options WHERE question_id=? ORDER BY sort_order');
            $options->execute([$question['id']]);
            $question['options'] = $options->fetchAll();
            $question['settings'] = json_decode((string)($question['settings_json'] ?? '{}'), true) ?: [];
            unset($question['settings_json']);
        }
        unset($question);
        $form['questions'] = $questions;
        return $form;
    }

    public static function saveForm(array $input, string $actorId): array
    {
        $title = trim((string)($input['title'] ?? ''));
        $type = (string)($input['form_type'] ?? 'survey');
        if ($title === '' || mb_strlen($title) > 180) throw HttpException::unprocessable('عنوان فرم الزامی و حداکثر ۱۸۰ نویسه است.');
        if (!in_array($type, self::FORM_TYPES, true)) throw HttpException::unprocessable('نوع فرم معتبر نیست.');
        if (!empty($input['is_anonymous_allowed'])) throw HttpException::unprocessable('ثبت ناشناس در نسخه فعلی پشتیبانی نمی‌شود.');
        $passScore = isset($input['pass_score']) && $input['pass_score'] !== '' ? (float)$input['pass_score'] : null;
        if ($passScore !== null && ($passScore < 0 || $passScore > 100)) throw HttpException::unprocessable('حدنصاب آزمون باید بین صفر تا صد باشد.');
        $opensAt = self::nullableDate($input['opens_at'] ?? null);
        $closesAt = self::nullableDate($input['closes_at'] ?? null);
        if ($opensAt !== null && $closesAt !== null && $closesAt < $opensAt) throw HttpException::unprocessable('زمان پایان فرم باید بعد از زمان آغاز باشد.');
        $questions = $input['questions'] ?? [];
        if (!is_array($questions) || count($questions) > 100) throw HttpException::unprocessable('ساختار سؤال‌ها معتبر نیست.');

        foreach ($questions as $index => $question) {
            $qType = (string)($question['question_type'] ?? '');
            if (!in_array($qType, self::QUESTION_TYPES, true)) throw HttpException::unprocessable('نوع سؤال در ردیف ' . ($index + 1) . ' معتبر نیست.');
            $prompt = trim((string)($question['prompt'] ?? ''));
            if ($prompt === '' || mb_strlen($prompt) > 2000) throw HttpException::unprocessable('متن سؤال در ردیف ' . ($index + 1) . ' الزامی است و نباید بیش از ۲۰۰۰ نویسه باشد.');
            if (mb_strlen((string)($question['help_text'] ?? '')) > 1000) throw HttpException::unprocessable('راهنمای سؤال بیش از حد طولانی است.');
            if ((float)($question['points'] ?? 0) < 0 || (float)($question['points'] ?? 0) > 10000) throw HttpException::unprocessable('امتیاز سؤال باید بین صفر تا ۱۰۰۰۰ باشد.');
            $options = $question['options'] ?? [];
            if (!is_array($options)) throw HttpException::unprocessable('گزینه‌های سؤال باید آرایه باشند.');
            foreach ($options as $option) {
                if (!is_array($option) || trim((string)($option['label'] ?? '')) === '' || mb_strlen((string)($option['label'] ?? '')) > 300) {
                    throw HttpException::unprocessable('متن گزینه‌های سؤال الزامی و حداکثر ۳۰۰ نویسه است.');
                }
            }
            if (in_array($qType, ['single_choice', 'multiple_choice', 'yes_no'], true) && (count($options) < 2 || count($options) > 20)) {
                throw HttpException::unprocessable('سؤال انتخابی باید بین ۲ تا ۲۰ گزینه داشته باشد.');
            }
            if ($type === 'quiz' && in_array($qType, ['single_choice', 'yes_no'], true)) {
                $correct = count(array_filter($options, static fn($o) => !empty($o['is_correct'])));
                if ($correct !== 1) throw HttpException::unprocessable('هر سؤال تک‌انتخابی آزمون باید دقیقاً یک پاسخ صحیح داشته باشد.');
            }
            if ($type === 'quiz' && $qType === 'multiple_choice' && count(array_filter($options, static fn($o) => !empty($o['is_correct']))) < 1) {
                throw HttpException::unprocessable('برای سؤال چندانتخابی آزمون حداقل یک پاسخ صحیح تعیین کنید.');
            }
        }

        return Database::transactional(function (\PDO $pdo) use ($input, $actorId, $title, $type, $questions, $passScore, $opensAt, $closesAt): array {
            $id = (string)($input['id'] ?? Uuid::v4());
            $st = $pdo->prepare('SELECT * FROM engagement_forms WHERE id=? AND deleted_at IS NULL');
            $st->execute([$id]);
            $existing = $st->fetch();
            $now = self::now();
            $version = $existing ? ((int)$existing['version'] + 1) : 1;
            $values = [
                $title,
                trim((string)($input['description'] ?? '')) ?: null,
                $type,
                'draft',
                $version,
                (int)!empty($input['is_anonymous_allowed']),
                (int)!empty($input['allow_multiple_submissions']),
                isset($input['max_attempts']) && (int)$input['max_attempts'] > 0 ? (int)$input['max_attempts'] : null,
                $passScore,
                $opensAt,
                $closesAt,
                $now,
            ];

            if ($existing) {
                $pdo->prepare('UPDATE engagement_forms SET title=?, description=?, form_type=?, status=?, version=?, is_anonymous_allowed=?, allow_multiple_submissions=?, max_attempts=?, pass_score=?, opens_at=?, closes_at=?, updated_at=? WHERE id=?')
                    ->execute([...$values, $id]);
                // سؤال‌های نسخه قبلی نگه داشته می‌شوند تا پاسخ‌های گذشته سالم بمانند.
                $pdo->prepare("UPDATE engagement_questions SET status='archived', updated_at=? WHERE form_id=? AND status='active'")
                    ->execute([$now, $id]);
            } else {
                $pdo->prepare('INSERT INTO engagement_forms (id,title,description,form_type,status,version,is_anonymous_allowed,allow_multiple_submissions,max_attempts,pass_score,opens_at,closes_at,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$id, $title, $values[1], $type, 'draft', $version, $values[5], $values[6], $values[7], $values[8], $values[9], $values[10], $actorId, $now, $now]);
            }

            foreach (array_values($questions) as $qIndex => $question) {
                $questionId = Uuid::v4();
                $settings = $question['settings'] ?? [];
                $pdo->prepare('INSERT INTO engagement_questions (id,form_id,question_type,prompt,help_text,is_required,points,settings_json,sort_order,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([
                        $questionId, $id, $question['question_type'], trim((string)$question['prompt']),
                        trim((string)($question['help_text'] ?? '')) ?: null, (int)!empty($question['is_required']),
                        max(0, (float)($question['points'] ?? 0)), json_encode($settings, JSON_UNESCAPED_UNICODE),
                        $qIndex, 'active', $now, $now,
                    ]);
                foreach (array_values($question['options'] ?? []) as $optionIndex => $option) {
                    $label = trim((string)($option['label'] ?? ''));
                    if ($label === '') continue;
                    $pdo->prepare('INSERT INTO engagement_options (id,question_id,label,value,is_correct,sort_order,created_at) VALUES (?,?,?,?,?,?,?)')
                        ->execute([Uuid::v4(), $questionId, $label, (string)($option['value'] ?? $label), (int)!empty($option['is_correct']), $optionIndex, $now]);
                }
            }

            self::audit($pdo, $actorId, 'engagement.form_saved', $id, ['version' => $version, 'form_type' => $type]);
            return self::getForm($id, true);
        });
    }

    public static function publishForm(string $formId, string $actorId): array
    {
        return Database::transactional(function (\PDO $pdo) use ($formId, $actorId): array {
            $form = self::getForm($formId, true);
            if ($form['status'] === 'published') throw HttpException::conflict('این نسخه از فرم قبلاً منتشر شده است. برای تغییر، آن را ویرایش و نسخه جدید منتشر کنید.');
            if (!$form['questions']) throw HttpException::unprocessable('برای انتشار فرم حداقل یک سؤال لازم است.');
            $snapshot = self::definitionSnapshot($form, true);
            $pdo->prepare('INSERT INTO engagement_form_revisions (id,form_id,version,snapshot_json,created_by,created_at) VALUES (?,?,?,?,?,?)')
                ->execute([Uuid::v4(), $formId, (int)$form['version'], json_encode($snapshot, JSON_UNESCAPED_UNICODE), $actorId, self::now()]);
            $pdo->prepare("UPDATE engagement_forms SET status='published', updated_at=? WHERE id=?")
                ->execute([self::now(), $formId]);
            self::audit($pdo, $actorId, 'engagement.form_published', $formId, ['version' => (int)$form['version']]);
            return self::getForm($formId, true);
        });
    }

    public static function publicForm(string $formId): array
    {
        $form = self::getForm($formId, false);
        if ($form['status'] !== 'published' || $form['deleted_at'] !== null) throw HttpException::notFound('فرم منتشرشده‌ای یافت نشد.');
        $now = self::now();
        if (!empty($form['opens_at']) && $form['opens_at'] > $now) throw HttpException::forbidden('زمان پاسخ‌گویی به این فرم هنوز آغاز نشده است.');
        if (!empty($form['closes_at']) && $form['closes_at'] < $now) throw HttpException::forbidden('مهلت پاسخ‌گویی به این فرم پایان یافته است.');
        $form['questions'] = array_map(static function (array $q): array {
            unset($q['is_correct'], $q['points']);
            return $q;
        }, $form['questions']);
        unset($form['created_by'], $form['deleted_at'], $form['max_attempts'], $form['allow_multiple_submissions']);
        return $form;
    }

    public static function submit(string $formId, ?string $userId, array $answers): array
    {
        if (!is_array($answers) || count($answers) > 100) throw HttpException::unprocessable('پاسخ‌های ارسالی معتبر نیستند.');
        return Database::transactional(function (\PDO $pdo) use ($formId, $userId, $answers): array {
            $st = $pdo->prepare("SELECT * FROM engagement_forms WHERE id=? AND status='published' AND deleted_at IS NULL");
            $st->execute([$formId]);
            $form = $st->fetch();
            if (!$form) throw HttpException::notFound('فرم منتشرشده‌ای یافت نشد.');
            $now = self::now();
            if (!empty($form['opens_at']) && $form['opens_at'] > $now) throw HttpException::forbidden('زمان پاسخ‌گویی هنوز آغاز نشده است.');
            if (!empty($form['closes_at']) && $form['closes_at'] < $now) throw HttpException::forbidden('مهلت پاسخ‌گویی پایان یافته است.');
            if ($userId === null && !(int)$form['is_anonymous_allowed']) throw HttpException::unauthorized('برای ثبت پاسخ به این فرم باید وارد حساب شوید.');

            if ($userId !== null) {
                $count = $pdo->prepare('SELECT COUNT(*) FROM engagement_submissions WHERE form_id=? AND user_id=? AND form_version=?');
                $count->execute([$formId, $userId, (int)$form['version']]);
                $attempts = (int)$count->fetchColumn();
                $maxAttempts = (int)($form['max_attempts'] ?? 0);
                if (!(int)$form['allow_multiple_submissions'] && $attempts > 0) throw HttpException::conflict('پاسخ شما قبلاً ثبت شده است.');
                if ($maxAttempts > 0 && $attempts >= $maxAttempts) throw HttpException::conflict('تعداد مجاز دفعات پاسخ‌گویی شما به پایان رسیده است.');
            } else {
                throw HttpException::unprocessable('ثبت ناشناس در نسخه فعلی هنوز فعال نشده است؛ برای ثبت پاسخ وارد حساب شوید.');
            }

            $definition = self::getForm($formId, true);
            $questionMap = [];
            foreach ($definition['questions'] as $question) $questionMap[$question['id']] = $question;
            $answerMap = [];
            foreach ($answers as $answer) {
                $qid = (string)($answer['question_id'] ?? '');
                if (!isset($questionMap[$qid]) || isset($answerMap[$qid])) throw HttpException::unprocessable('پرسش پاسخ معتبر نیست یا تکرار شده است.');
                $answerMap[$qid] = $answer;
            }

            $score = 0.0;
            $maxScore = 0.0;
            $answerRows = [];
            foreach ($definition['questions'] as $question) {
                $qid = $question['id'];
                $answer = $answerMap[$qid] ?? [];
                if ((int)$question['is_required'] === 1 && !self::hasAnswer($answer)) {
                    throw HttpException::unprocessable('پاسخ به سؤال «' . $question['prompt'] . '» الزامی است.');
                }
                $selected = array_values(array_unique(array_map('strval', (array)($answer['option_ids'] ?? []))));
                $validOptions = array_column($question['options'], 'id');
                foreach ($selected as $optionId) if (!in_array($optionId, $validOptions, true)) throw HttpException::unprocessable('یکی از گزینه‌های انتخاب‌شده معتبر نیست.');
                if ($question['question_type'] === 'single_choice' && count($selected) > 1) throw HttpException::unprocessable('برای این سؤال فقط یک گزینه انتخاب کنید.');
                if ($question['question_type'] === 'yes_no' && count($selected) > 1) throw HttpException::unprocessable('برای این سؤال فقط یک گزینه انتخاب کنید.');

                $correct = null;
                $awarded = null;
                if ($form['form_type'] === 'quiz' && in_array($question['question_type'], ['single_choice', 'multiple_choice', 'yes_no'], true)) {
                    $points = (float)$question['points'];
                    $maxScore += $points;
                    $correctIds = array_column(array_filter($question['options'], static fn($o) => (int)$o['is_correct'] === 1), 'id');
                        sort($correctIds);
                        $selectedSorted = $selected;
                        sort($selectedSorted);
                        $correct = $correctIds === $selectedSorted;
                        $awarded = $correct ? $points : 0.0;
                    $score += $awarded;
                }
                $text = isset($answer['text']) ? trim((string)$answer['text']) : null;
                if ($text !== null && mb_strlen($text) > 10000) throw HttpException::unprocessable('پاسخ متنی بیش از حد طولانی است.');
                $numeric = null;
                if ($question['question_type'] === 'rating' && self::hasAnswer($answer)) {
                    $rawNumeric = $answer['numeric_value'] ?? null;
                    if (!is_numeric($rawNumeric) || (float)$rawNumeric < 1 || (float)$rawNumeric > 5 || floor((float)$rawNumeric) !== (float)$rawNumeric) {
                        throw HttpException::unprocessable('امتیاز باید یک عدد صحیح بین ۱ تا ۵ باشد.');
                    }
                    $numeric = (float)$rawNumeric;
                } elseif (isset($answer['numeric_value']) && $answer['numeric_value'] !== '') {
                    throw HttpException::unprocessable('پاسخ عددی فقط برای سؤال امتیازدهی مجاز است.');
                }
                $answerRows[] = [$qid, $text, $selected ? json_encode($selected) : null, $numeric, $correct, $awarded];
            }

            $attemptNo = 1;
            if ($userId !== null) {
                // attempt_no در کل تاریخچه فرم یکتا می‌ماند؛ محدودیت دفعات در بالا فقط برای نسخه جاری سنجیده شد.
                $st = $pdo->prepare('SELECT COALESCE(MAX(attempt_no),0)+1 FROM engagement_submissions WHERE form_id=? AND user_id=?');
                $st->execute([$formId, $userId]);
                $attemptNo = (int)$st->fetchColumn();
            }
            $passed = $form['form_type'] === 'quiz' && $form['pass_score'] !== null
                ? ($maxScore > 0 ? (($score / $maxScore) * 100 >= (float)$form['pass_score']) : false)
                : null;
            $submissionId = Uuid::v4();
            $pdo->prepare('INSERT INTO engagement_submissions (id,form_id,user_id,form_version,attempt_no,status,score,max_score,passed,definition_snapshot,started_at,submitted_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([
                    $submissionId, $formId, $userId, (int)$form['version'], $attemptNo, 'submitted',
                    $form['form_type'] === 'quiz' ? $score : null,
                    $form['form_type'] === 'quiz' ? $maxScore : null,
                    $passed === null ? null : (int)$passed,
                    json_encode(self::definitionSnapshot($definition, false), JSON_UNESCAPED_UNICODE),
                    $now, $now,
                ]);
            $insert = $pdo->prepare('INSERT INTO engagement_answers (id,submission_id,question_id,answer_text,selected_option_ids,numeric_value,is_correct,points_awarded,created_at) VALUES (?,?,?,?,?,?,?,?,?)');
            foreach ($answerRows as [$qid, $text, $selected, $numeric, $correct, $awarded]) {
                $insert->execute([Uuid::v4(), $submissionId, $qid, $text, $selected, $numeric, $correct === null ? null : (int)$correct, $awarded, $now]);
            }
            return [
                'submission_id' => $submissionId,
                'status' => 'submitted',
                'score' => $form['form_type'] === 'quiz' ? $score : null,
                'max_score' => $form['form_type'] === 'quiz' ? $maxScore : null,
                'passed' => $passed,
            ];
        });
    }

    public static function report(string $formId): array
    {
        $form = self::getForm($formId, true);
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT COUNT(*) total, AVG(score) average_score, SUM(CASE WHEN passed=1 THEN 1 ELSE 0 END) passed_count FROM engagement_submissions WHERE form_id=?');
        $st->execute([$formId]);
        $summary = $st->fetch() ?: [];

        // گزارش همه نسخه‌ها؛ سؤال‌های آرشیوشده به‌دلیل پاسخ‌های تاریخی حفظ می‌شوند.
        $revisionMap = [];
        $revisions = $pdo->prepare('SELECT version,snapshot_json FROM engagement_form_revisions WHERE form_id=? ORDER BY version');
        $revisions->execute([$formId]);
        foreach ($revisions->fetchAll() as $revision) {
            $snapshot = json_decode((string)$revision['snapshot_json'], true) ?: [];
            foreach (($snapshot['questions'] ?? []) as $question) $revisionMap[$question['id']] = (int)$revision['version'];
        }

        $allQuestions = $pdo->prepare('SELECT * FROM engagement_questions WHERE form_id=? ORDER BY created_at,sort_order');
        $allQuestions->execute([$formId]);
        $questions = [];
        foreach ($allQuestions->fetchAll() as $question) {
            $optionsQuery = $pdo->prepare('SELECT id,label FROM engagement_options WHERE question_id=? ORDER BY sort_order');
            $optionsQuery->execute([$question['id']]);
            $options = $optionsQuery->fetchAll();
            $answerQuery = $pdo->prepare('SELECT answer_text,selected_option_ids,numeric_value FROM engagement_answers WHERE question_id=?');
            $answerQuery->execute([$question['id']]);
            $rows = $answerQuery->fetchAll();
            $optionCounts = [];
            foreach ($options as $option) $optionCounts[$option['id']] = ['option_id' => $option['id'], 'label' => $option['label'], 'count' => 0];
            $textAnswers = [];
            foreach ($rows as $row) {
                foreach ((array)json_decode((string)($row['selected_option_ids'] ?? '[]'), true) as $optionId) {
                    if (isset($optionCounts[$optionId])) $optionCounts[$optionId]['count']++;
                }
                $text = trim((string)($row['answer_text'] ?? ''));
                if ($text !== '') $textAnswers[] = $text;
                if ($row['numeric_value'] !== null) $textAnswers[] = (string)$row['numeric_value'];
            }
            $questions[] = [
                'question' => $question['prompt'],
                'version' => $revisionMap[$question['id']] ?? null,
                'archived' => $question['status'] === 'archived',
                'response_count' => count($rows),
                'options' => array_values($optionCounts),
                'text_answers' => array_slice($textAnswers, 0, 200),
            ];
        }
        $recent = $pdo->prepare('SELECT s.id,s.user_id,u.display_name,u.mobile,s.form_version,s.attempt_no,s.status,s.score,s.max_score,s.passed,s.submitted_at FROM engagement_submissions s LEFT JOIN users u ON u.id=s.user_id WHERE s.form_id=? ORDER BY s.submitted_at DESC LIMIT 100');
        $recent->execute([$formId]);
        return [
            'form' => ['id' => $form['id'], 'title' => $form['title'], 'type' => $form['form_type'], 'version' => $form['version']],
            'summary' => $summary,
            'questions' => $questions,
            'recent_submissions' => $recent->fetchAll(),
        ];
    }

    public static function exportCsv(string $formId): string
    {
        $form = self::getForm($formId, true);
        $pdo = Database::pdo();
        $questionRows = $pdo->prepare('SELECT id,prompt FROM engagement_questions WHERE form_id=?');
        $questionRows->execute([$formId]);
        $questionLabels = [];
        foreach ($questionRows->fetchAll() as $question) $questionLabels[$question['id']] = $question['prompt'];

        $optionRows = $pdo->prepare('SELECT o.id,o.label,q.id AS question_id FROM engagement_options o JOIN engagement_questions q ON q.id=o.question_id WHERE q.form_id=?');
        $optionRows->execute([$formId]);
        $optionLabels = [];
        foreach ($optionRows->fetchAll() as $option) $optionLabels[$option['id']] = $option['label'];

        $submissions = $pdo->prepare('SELECT id,user_id,form_version,attempt_no,score,max_score,passed,submitted_at FROM engagement_submissions WHERE form_id=? ORDER BY submitted_at');
        $submissions->execute([$formId]);
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, ['form_title','form_type','submission_id','user_id','form_version','attempt_no','submitted_at','question','answer','score','max_score','passed']);
        foreach ($submissions->fetchAll() as $submission) {
            $answers = $pdo->prepare('SELECT question_id,answer_text,selected_option_ids,numeric_value FROM engagement_answers WHERE submission_id=? ORDER BY created_at');
            $answers->execute([$submission['id']]);
            foreach ($answers->fetchAll() as $answer) {
                $selected = (array)json_decode((string)($answer['selected_option_ids'] ?? '[]'), true);
                $labels = array_values(array_filter(array_map(static fn($id) => $optionLabels[$id] ?? null, $selected)));
                $value = $answer['answer_text'] ?? '';
                if ($labels) $value = implode(' | ', $labels);
                elseif ($answer['numeric_value'] !== null) $value = (string)$answer['numeric_value'];
                $cells = [
                    $form['title'], $form['form_type'], $submission['id'], $submission['user_id'],
                    $submission['form_version'], $submission['attempt_no'], $submission['submitted_at'],
                    $questionLabels[$answer['question_id']] ?? '', $value,
                    $submission['score'], $submission['max_score'], $submission['passed'],
                ];
                $cells = array_map(static function ($cell): string {
                    $value = (string)($cell ?? '');
                    return preg_match('/^[=+\-@\t\r]/u', $value) ? "'" . $value : $value;
                }, $cells);
                fputcsv($stream, $cells);
            }
        }
        rewind($stream);
        $csv = stream_get_contents($stream) ?: '';
        fclose($stream);
        return "\xEF\xBB\xBF" . $csv;
    }

    private static function hasAnswer(array $answer): bool
    {
        return (trim((string)($answer['text'] ?? '')) !== '')
            || !empty($answer['option_ids'])
            || (isset($answer['numeric_value']) && $answer['numeric_value'] !== '');
    }

    private static function now(): string
    {
        return Database::pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? gmdate('Y-m-d H:i:s')
            : gmdate('c');
    }

    private static function nullableDate(mixed $value): ?string
    {
        if ($value === null || $value === '') return null;
        $date = strtotime((string)$value);
        if ($date === false) throw HttpException::unprocessable('تاریخ فرم معتبر نیست.');
        return Database::pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? gmdate('Y-m-d H:i:s', $date)
            : gmdate('c', $date);
    }

    private static function definitionSnapshot(array $form, bool $withAnswers): array
    {
        $questions = [];
        foreach ($form['questions'] as $question) {
            $q = [
                'id' => $question['id'],
                'type' => $question['question_type'],
                'prompt' => $question['prompt'],
                'required' => (bool)$question['is_required'],
                'points' => (float)$question['points'],
                'options' => [],
            ];
            foreach ($question['options'] as $option) {
                $o = ['id' => $option['id'], 'label' => $option['label'], 'value' => $option['value']];
                if ($withAnswers) $o['is_correct'] = (bool)$option['is_correct'];
                $q['options'][] = $o;
            }
            $questions[] = $q;
        }
        return ['id' => $form['id'], 'version' => (int)$form['version'], 'form_type' => $form['form_type'], 'title' => $form['title'], 'questions' => $questions];
    }

    private static function audit(\PDO $pdo, string $actorId, string $event, string $targetId, array $summary): void
    {
        $pdo->prepare('INSERT INTO admin_audit_events (id,actor_user_id,event_key,target_type,target_id,after_summary,created_at) VALUES (?,?,?,?,?,?,?)')
            ->execute([Uuid::v4(), $actorId, $event, 'engagement_form', $targetId, json_encode($summary, JSON_UNESCAPED_UNICODE), self::now()]);
    }
}
