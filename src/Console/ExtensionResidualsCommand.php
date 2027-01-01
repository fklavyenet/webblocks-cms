<?php

namespace WebBlocks\Cms\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\Console\Output\OutputInterface;
use WebBlocks\Cms\Support\Extensions\Ownership\ResidualInventory;

final class ExtensionResidualsCommand extends Command
{
  protected $signature = 'cms:extension-residuals
    {--kind=} {--package=} {--version-filter=} {--removed=} {--since=} {--site=} {--size=}
    {--verification=} {--blocker=} {--page=} {--preview= : Installation ID}
    {--scope= : Resource scope for a preview} {--measure : Bound row counts in the preview}
    {--json : Print the same structured metadata as the API}';

  protected $description = 'Inspect retained extension data without executing any removal';

  public function handle(ResidualInventory $inventory): int
  {
    $id = $this->option('preview');
    $input = [];
    foreach (['kind', 'package', 'version-filter', 'removed', 'since', 'site', 'size', 'verification', 'blocker', 'page', 'scope', 'measure'] as $key) {
      $value = $this->option($key);
      if ($value !== null && $value !== false) {
        $input[$key === 'version-filter' ? 'version' : $key] = $value;
      }
    }
    $rules = ResidualInventory::rules($id !== null);
    if (array_diff_key($input, $rules) || Validator::make($input, $rules)->fails()
      || ($id !== null && ! preg_match('/\A[1-9][0-9]{0,17}\z/', $id))) {
      $this->error(__('webblocks-cms::residuals.invalid'));

      return self::INVALID;
    }
    try {
      if ($id === null) {
        $rows = $inventory->listing($input);
        $data = ['data' => $rows->items(), 'page' => $rows->currentPage(), 'last_page' => $rows->lastPage(),
          'total' => $rows->total(), 'executable' => false];
      } else {
        $actor = 'cli:'.(function_exists('posix_geteuid') ? posix_geteuid() : get_current_user());
        $data = $inventory->preview((int) $id, $actor, $input);
      }
      $this->output->writeln(json_encode($data, JSON_THROW_ON_ERROR | ($this->option('json') ? 0 : JSON_PRETTY_PRINT)),
        OutputInterface::OUTPUT_RAW);

      return self::SUCCESS;
    } catch (\Throwable) {
      $this->error(__('webblocks-cms::residuals.unavailable'));

      return self::FAILURE;
    }
  }
}
