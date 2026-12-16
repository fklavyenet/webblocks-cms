<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use WebBlocks\Cms\Models\ContactMessage;
use WebBlocks\Cms\Policies\ContactAntispamPolicy;

final class UpdateContactMessageStatusRequest extends FormRequest
{
  public function authorize(): bool
  {
    return $this->route('contactMessage') instanceof ContactMessage && app(ContactAntispamPolicy::class)->moderate($this->user(), $this->route('contactMessage'));
  }

  public function rules(): array
  {
    return ['status' => ['required', Rule::in(ContactMessage::statuses())]];
  }
}
