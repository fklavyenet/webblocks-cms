<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use WebBlocks\Cms\Models\ContactMessage;
use WebBlocks\Cms\Policies\ContactAntispamPolicy;

final class ContactAntispamRequest extends FormRequest
{
  public function authorize(): bool
  {
    return $this->route('contactMessage') instanceof ContactMessage && app(ContactAntispamPolicy::class)->moderate($this->user(), $this->route('contactMessage'));
  }

  public function rules(): array
  {
    return $this->routeIs('admin.contact-messages.antispam.feedback') ? ['label' => ['required', 'in:spam,ham']] : [];
  }
}
