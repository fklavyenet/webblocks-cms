<?php

namespace WebBlocks\Cms\Support\Seo;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

final class SeoAuditScopeSchema
{
  public static function ensure(): void
  {
    if (Schema::hasTable('wbcms_seo_audits') && ! Schema::hasColumn('wbcms_seo_audits', 'content_scope')) {
      Schema::table('wbcms_seo_audits', function (Blueprint $table): void {
        // Historical runs inspected every workflow state. New runs choose explicitly.
        $table->string('content_scope', 16)->default('all');
      });
    }
    if (Schema::hasTable('wbcms_seo_audits') && ! Schema::hasColumn('wbcms_seo_audits', 'comparison_audit_id')) {
      Schema::table('wbcms_seo_audits', function (Blueprint $table): void {
        $table->unsignedBigInteger('comparison_audit_id')->nullable();
      });
    }
  }
}
