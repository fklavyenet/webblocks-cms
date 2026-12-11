<?php

namespace WebBlocks\Cms\Support\Locales;

enum SiteLocaleSelection
{
  /** Existing disabled assignments and deliberate removal remain available. */
  case Interactive;
  /** Every selection is enabled and translations prevent detachment. */
  case Automated;
}
