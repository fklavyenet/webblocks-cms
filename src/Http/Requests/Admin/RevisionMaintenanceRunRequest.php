<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use WebBlocks\Cms\Models\JobRun;
use WebBlocks\Cms\Policies\RevisionMaintenancePolicy;

final class RevisionMaintenanceRunRequest extends FormRequest
{
  public function authorize(): bool
  {
    $run = $this->route('jobRun');

    return $run instanceof JobRun && app(RevisionMaintenancePolicy::class)->run($this, $run);
  }

  public function rules(): array
  {
    return ['action' => ['sometimes', Rule::in(['pause', 'cancel'])]];
  }
}
