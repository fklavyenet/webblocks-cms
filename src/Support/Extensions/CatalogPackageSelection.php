<?php

namespace WebBlocks\Cms\Support\Extensions;

/** Selection intent is independent of the transport and package installer. */
enum CatalogPackageSelection
{
  /** Catalog form: preserve native installation/reinstallation behavior. */
  case Catalog;

  /** Installed-package list: recheck the selected current update candidate. */
  case InstalledUpdate;

  /** Explicit API intent: the package must not already be installed. */
  case Install;

  /** Explicit API intent: advance an existing installation. */
  case Update;
}
