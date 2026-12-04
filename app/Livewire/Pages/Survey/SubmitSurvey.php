<?php

declare(strict_types=1);

namespace App\Livewire\Pages\Survey;

use App\Enums\QuestionType;
use App\Models\Answer;
use App\Models\AnswerOption;
use App\Models\Question;
use App\Models\Response;
use App\Models\Survey;
use Closure;
use Illuminate\Contracts\View\Factory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Mary\Traits\Toast;
use Throwable;

#[Layout('components.layouts.public')]
final class SubmitSurvey extends Component
{
    use Toast;
    use WithFileUploads;

    public const array ALLOWED_MIME_TYPES = [
        'text/plain',
        'text/markdown',
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/svg+xml',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-powerpoint',
        'application/vnd.oasis.opendocument.text',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'application/vnd.oasis.opendocument.spreadsheet',
        'application/vnd.oasis.opendocument.presentation',
    ];

    public Survey $survey;

    public string $title;

    public string $description;

    /**
     * @var array<int, array{
     *     id: string,
     *     question_text: string,
     *     type: string,
     *     is_required: bool,
     *     order_index: int,
     *     options: array<int, array{id: string, option_text: string}>
     * }>
     */
    public array $questions;

    /**
     * @var array<string, TemporaryUploadedFile|array<string>|string|null>
     */
    public array $response = [];

    public function mount(string $id): void
    {
        $this->survey = Survey::query()->findOrFail($id);
        $this->title = $this->survey->title;
        $this->description = $this->survey->description ?? '';

        if (
            $this->survey->end_date?->isPast() === true
            && $this->survey->is_active
            && is_null($this->survey->auto_closed_at)
        ) {
            $this->survey->is_active = false;
            $this->survey->auto_closed_at = now();
            $this->survey->save();

            abort(404);
        }

        abort_unless($this->survey->is_active, 404);

        $this->questions = $this->loadQuestions();

        abort_if($this->questions === [], 404);

        foreach ($this->questions as $question) {
            if ($question['type'] === QuestionType::FILE->name) {
                $this->response[$question['id']] = null;
            }
        }
    }

    /**
     * @return array<int, array{
     *     id: string,
     *     question_text: string,
     *     type: string,
     *     is_required: bool,
     *     order_index: int,
     *     options: array<int, array{id: string, option_text: string}>
     * }>
     */
    public function loadQuestions(): array
    {
        /** @phpstan-ignore-next-line */
        return Question::with(['options' => function (HasMany $query): void {
            $query->orderBy('order_index');
        }])
            ->whereSurveyId($this->survey->id)
            ->orderBy('order_index')
            ->get(['id', 'question_text', 'type', 'is_required', 'order_index'])
            ->toArray();
    }

    /**
     * @throws Throwable
     */
    public function submitSurvey(): void
    {
        $rules = [];

        foreach ($this->questions as $question) {
            $questionId = $question['id'];
            $isRequired = $question['is_required'];

            $baseRule = match ($question['type']) {
                QuestionType::TEXT->value => ['string', 'max:255'],

                QuestionType::MULTIPLE_CHOICE->value => [
                    'array',
                    function (string $attribute, array $value, Closure $fail) use ($question): void {
                        $validOptionIds = collect($question['options'])->pluck('id')->toArray();
                        foreach (array_keys($value) as $optionId) {
                            if (! in_array($optionId, $validOptionIds, true)) {
                                $fail(__('Invalid option selected'));
                            }
                        }
                    },
                ],

                QuestionType::FILE->value => [
                    'file',
                    'max:10240',
                    'mimetypes:'.implode(',', self::ALLOWED_MIME_TYPES),
                    function (string $attribute, TemporaryUploadedFile $value, Closure $fail): void {
                        if (! $value->isValid()) {
                            $fail(__('Invalid file upload'));

                            return;
                        }

                        if (mb_strlen($value->getClientOriginalName()) > 255) {
                            $fail(__('The file name must not exceed 255 characters.'));
                        }
                    },
                ],
            };

            if ($isRequired) {
                array_unshift($baseRule, 'required');
            } else {
                array_unshift($baseRule, 'nullable');
            }

            $rules["response.$questionId"] = $baseRule;
        }

        try {
            $this->validate($rules);
        } catch (ValidationException $validationException) {
            $failedFields = array_keys($validationException->validator->failed());

            foreach ($failedFields as $field) {
                $questionId = str_replace('response.', '', $field);
                $file = $this->response[$questionId] ?? null;

                if ($file instanceof TemporaryUploadedFile) {
                    $path = 'livewire-tmp/'.$file->getFilename();

                    if (Storage::disk('local')->exists($path)) {
                        Log::warning('File upload violated validation.', [
                            'question_id' => $questionId,
                            'original_name' => $file->getClientOriginalName(),
                            'mime_type' => $file->getMimeType(),
                            'size_kb' => round($file->getSize() / 1024, 2),
                            'ip' => request()->ip(),
                            'user_agent' => request()->userAgent(),
                            'session_id' => session()->getId(),
                        ]);

                        Storage::disk('local')->delete($path);
                    }
                }

                $this->response[$questionId] = null;
            }

            throw $validationException;
        }

        DB::transaction(function (): void {
            $response = Response::query()->create([
                'survey_id' => $this->survey->id,
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'submitted_at' => Date::now(),
            ]);

            foreach ($this->questions as $question) {
                if (blank($this->response[$question['id']] ?? null)) {
                    continue;
                }

                /** @var TemporaryUploadedFile|array<string>|string $data */
                $data = $this->response[$question['id']];

                $answer = Answer::query()->create([
                    'question_id' => $question['id'],
                    'response_id' => $response->id,
                    'answer_text' => $question['type'] === QuestionType::TEXT->value
                        ? $data
                        : null,
                    'file_path' => $question['type'] === QuestionType::FILE->value && $data instanceof TemporaryUploadedFile
                        ? $data->store('surveys/'.$response->id)
                        : null,
                    'original_file_name' => $question['type'] === QuestionType::FILE->value && $data instanceof TemporaryUploadedFile
                        ? $data->getClientOriginalName()
                        : null,
                ]);

                if (is_array($data) && $question['type'] === QuestionType::MULTIPLE_CHOICE->value) {
                    foreach (array_keys($data) as $optionId) {
                        AnswerOption::query()->create([
                            'answer_id' => $answer->id,
                            'question_option_id' => $optionId,
                        ]);
                    }
                }
            }
        });

        $this->redirect(route('surveys.thank-you'));
    }

    public function render(): Factory|View
    {
        return view('livewire.pages.survey.submit')
            ->title($this->title);
    }
}
