<?php

declare(strict_types=1);

namespace App\Modules\Comment\Requests;

use App\Modules\Comment\Concerns\NormalizesCommentContent;
use App\Modules\Comment\Models\Comment;
use App\Support\Translation\TranslatedText;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

class CommentUpdateRequest extends FormRequest
{
    use HasFluentRules;
    use NormalizesCommentContent;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, FluentRuleContract>
     */
    public function rules(): array
    {
        return [
            'content' => FluentRule::string()
                ->required(message: TranslatedText::of('comment/thread.validation.content_required'))
                ->max(Comment::CONTENT_MAX_LENGTH, message: TranslatedText::of('comment/thread.validation.content_max')),
        ];
    }
}
