<?php

namespace WebBlocks\Cms\Support\Translations;

use WebBlocks\Cms\Models\Locale;

final class LocaleDirection
{
  // Direction metadata, not language-pack availability. Explicit scripts win.
  // Direction metadata: Copyright © 1991-2025 Unicode, Inc.
  // Unicode License v3 notice: resources/licenses/unicode-3.0.txt.
  // Derived from Unicode CLDR release-48 common/properties/scriptMetadata.txt
  // and common/supplemental/likelySubtags.xml (https://github.com/unicode-org/cldr).
  private const RTL_SCRIPTS =
    'adlm arab armi avst chrs cprt elym gara hatr hebr hung khar lydi mand mani mend merc mero narb nbat '.
    'nkoo orkh ougr palm phli phlp phnx prti rohg samr sarb sidt sogd sogo syrc thaa yezi';

  private const RTL_LANGUAGES =
    'aao abh abv acm acq acw acx adf ae aeb aec aee aeq afb aib aii aij aiq amw apc apd ar arc arq ars '.
    'ary arz ask atn auj auz avd avl ayh ayl ayn ayp azb bal bdz bej bft bgn bgp bhe bhm bhn bjf bjm bqi '.
    'brh brk bsh bsk chg cja ckb clh czk dcc def deh dgl dmk dml dv ecy esh fa fay faz fia fub gbz ggg '.
    'gha ghr gig gjk gju glh glk grr gwc gwf gwt gzi hac haz hbo he hkh hnd hno hoh hrt hrz hss huy isk '.
    'itk iw jad jat jbe jbn jdg ji jnd jog jpa jpr jrb jye kbu kby kcy kfm khw klj kmz kqd ks ktl kvx kxp '.
    'lad lah lhs lki lrc lrk lrl lsa lsd lss luv luz mby mde mey mfa mfi mhj mid mki mnj mve mvy myz mzb '.
    'mzn nli nlm nqo ntz nyq oar obm odk oru ota otk oui pal pbt pgd phl phn phr phv plk prc prd prx ps '.
    'psh psi pst qxq rdb rhg rmt sam sbn scl sd sdb sdf sdg sdh sds sgr sgy shd shm shu shv siy siz skr '.
    'smp smy sog sqo sqt srh srz ssh sts swb syc syn syr tjo tks tmr tov tra trg trm trw ug ur ush uzs '.
    'vaf vgr vmh wbk wlo wne wni wsv xco xhe xka xkc xkj xkp xld xly xmn xmr xna xpr xsa xsd xvi ydg yhd '.
    'yi yih yud zba zdj zrp zum';

  // Only territory overrides that change the primary language's direction.
  private const REGION_OVERRIDES = [
    'az-iq' => true,
    'az-ir' => true,
    'ha-cm' => true,
    'ha-sd' => true,
    'kk-af' => true,
    'kk-cn' => true,
    'kk-ir' => true,
    'kk-mn' => true,
    'ku-iq' => true,
    'ku-ir' => true,
    'ku-lb' => true,
    'ky-cn' => true,
    'mey-sn' => false,
    'ms-cc' => true,
    'pa-pk' => true,
    'sd-in' => false,
    'tg-pk' => true,
    'ug-kz' => false,
    'ug-mn' => false,
    'uz-af' => true,
  ];

  public static function for(?string $locale): string
  {
    $code = Locale::normalizeCode($locale);
    if (! Locale::isValidCode($code)) {
      return 'ltr';
    }

    $parts = explode('-', $code);
    $language = array_shift($parts);
    $region = null;
    foreach ($parts as $part) {
      if (preg_match('/\A[a-z]{4}\z/', $part)) {
        return in_array($part, explode(' ', trim(self::RTL_SCRIPTS)), true) ? 'rtl' : 'ltr';
      }
      if (preg_match('/\A(?:[a-z]{2}|[0-9]{3})\z/', $part)) {
        $region = $part;
      }
    }

    $rtl = self::REGION_OVERRIDES[$language.'-'.$region]
      ?? in_array($language, explode(' ', trim(self::RTL_LANGUAGES)), true);

    return $rtl ? 'rtl' : 'ltr';
  }
}
