<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

class RecoverDependencySecurityRequest extends RunSystemUpdateRequest
{
  public function rules(): array
  {
    return ['reason' => ['required', 'string', 'min:3', 'max:1000']];
  }
}
