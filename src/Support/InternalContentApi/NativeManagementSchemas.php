<?php

namespace WebBlocks\Cms\Support\InternalContentApi;

use WebBlocks\Cms\Support\Extensions\Ownership\ResidualInventory;
use WebBlocks\Cms\Support\Mail\VerificationEmailTemplates;
use WebBlocks\Cms\Support\Pages\LayoutMarkup;
use WebBlocks\Cms\Support\System\RequestSecuritySettings;

/** Wire shapes only; native FormRequests remain the validation authority. */
final class NativeManagementSchemas
{
  public static function body(string $name): ?array
  {
    $s = ['type' => 'string'];
    $i = ['type' => 'integer'];
    $b = ['type' => 'boolean'];
    $ids = ['type' => 'array', 'items' => $i];
    $archive = ['type' => 'string', 'format' => 'binary'];
    $fields = [];
    $required = [];
    $multipart = false;
    if ($name === 'extension-removal-plans.execute') {
      $fields = ['plan' => $s, 'package' => $s, 'idempotency_key' => $s + ['format' => 'uuid'],
        'confirm' => ['type' => 'integer', 'const' => 1], 'action' => $s + ['enum' => ['execute', 'resume', 'restore']]];
      $required = array_keys($fields);
    } elseif ($name === 'extensions.removal-plans') {
      $fields = ['scope' => ['type' => 'string', 'enum' => ResidualInventory::SCOPES, 'default' => 'all'],
        'measure' => ['type' => 'boolean', 'default' => false]];
    } elseif (str_starts_with($name, 'page-layouts.slots.')) {
      $fields = ['slot_type_id' => $i, 'slot_name' => $s, 'label' => $s, 'description' => $s,
        'html_element' => ['type' => 'string', 'enum' => LayoutMarkup::allowedElements()],
        'html_id' => $s, 'css_classes' => $s, 'is_required' => $b, 'is_active' => $b, 'sort_order' => $i];
      $required = ['slot_type_id'];
    } elseif (str_starts_with($name, 'page-layouts.')) {
      $fields = ['name' => $s, 'handle' => $s, 'description' => $s, 'is_active' => $b, 'sort_order' => $i, 'body_class' => $s];
      $required = ['name'];
    } elseif (str_starts_with($name, 'block-types.')) {
      $fields = ['name' => $s, 'slug' => $s, 'description' => $s, 'category' => $s, 'source_type' => $s,
        'is_container' => $b, 'sort_order' => $i, 'status' => ['type' => 'string', 'enum' => ['draft', 'published']]];
      $required = ['name', 'sort_order', 'status'];
    } elseif (str_starts_with($name, 'dynamic-content.')) {
      $fields = ['source' => $s, 'site' => $i, 'page_id' => $i, 'block_id' => $i, 'template_id' => $i, 'slot_id' => $i,
        'locale' => $s, 'version' => $s, 'collection' => ['type' => 'object', 'properties' => [
          'source' => $s, 'template_block_id' => $i, 'limit' => $i, 'filter_field' => $s, 'filter_value' => $s,
          'sort_field' => $s, 'sort_direction' => ['type' => 'string', 'enum' => ['asc', 'desc']], 'paginate' => $b,
          'per_page' => $i, 'empty_behavior' => ['type' => 'string', 'enum' => ['hide_template', 'keep_template']],
          'error_behavior' => ['type' => 'string', 'enum' => ['hide_template', 'keep_template']]]],
        'mappings' => ['type' => 'object', 'description' => 'Block id -> target -> source|record|field selection; empty selection removes a mapping.', 'additionalProperties' => ['type' => 'object', 'additionalProperties' => ['type' => ['string', 'null']]]]];
      $required = ['source', 'page_id'];
      if ($name === 'dynamic-content.save') {
      $required = [...$required, 'version', 'block_id'];
      }
      if ($name === 'dynamic-content.starter') {
      $required[] = 'slot_id';
      }
    } elseif (str_starts_with($name, 'automatic-pages.')) {
      if ($name === 'automatic-pages.activate') {
      $fields = ['digest' => $s];
      $required = ['digest'];
      } elseif ($name === 'automatic-pages.pause') {
      $fields = ['revision' => $i];
      $required = ['revision'];
      } else {
        $fields = ['name' => $s, 'site_id' => $i, 'source_handle' => $s, 'template_page_id' => $i, 'catalogue_page_id' => ['type' => ['integer', 'null']], 'base_path' => $s, 'revision' => $i];
        $required = ['name', 'site_id', 'source_handle', 'template_page_id', 'base_path'];
        if ($name === 'automatic-pages.update') {
        $required[] = 'revision';
        }
      }
    } elseif ($name === 'sites.clone.store') {
      $fields = ['source_site_id' => $i, 'target_identifier' => $s, 'target_name' => $s, 'target_handle' => $s, 'target_domain' => $s,
        'with_navigation' => $b, 'with_media' => $b, 'copy_media_files' => $b, 'with_translations' => $b, 'overwrite_target' => $b, 'dry_run' => $b];
      $required = ['source_site_id', 'target_identifier'];
    } elseif ($name === 'sites.promote.dry-run') {
      $fields = ['archive' => $archive, 'target_site_id' => $i, 'strategy' => ['type' => 'string', 'enum' => ['additive_update', 'mirror']], 'apply_assets' => $b];
      $required = ['archive', 'target_site_id'];
      $multipart = true;
    } elseif ($name === 'sites.promote.apply') {
    $fields = ['plan_token' => $s];
    $required = ['plan_token'];
    } elseif ($name === 'sites.destroy') {
    $fields = ['confirm_delete' => ['type' => 'boolean', 'const' => true]];
    $required = ['confirm_delete'];
    } elseif (in_array($name, ['sites.store', 'sites.update'], true)) {
      $fields = ['name' => $s, 'handle' => $s, 'domain' => $s, 'is_primary' => $b, 'maintenance_mode' => $b, 'locale_ids' => $ids, 'display_name' => $s,
        'tagline' => $s, 'favicon_media_id' => $i, 'dark_favicon_media_id' => $i, 'social_image_media_id' => $i, 'contact_recipient_email' => $s,
        'timezone' => $s, 'seo_title' => $s, 'seo_description' => $s, 'seo_keywords' => $s, 'custom_head_html' => $s,
        'public_theme_preset' => $s, 'brand_accent' => $s, 'brand_accent_secondary' => $s, 'brand_surface' => $s,
        'brand_text' => $s, 'brand_font_heading' => $s, 'brand_font_body' => $s,
        'notification_settings' => ['type' => 'object', 'description' => 'The native site notification policy.']];
      $required = ['name'];
    } elseif ($name === 'site-transfers.exports.store') {
      $fields = ['site_id' => $i, 'includes_media' => $b, 'page_ids' => $ids];
      $required = ['site_id'];
    } elseif (in_array($name, ['site-transfers.imports.inspect', 'system.backups.upload.store'], true)) {
      $fields = ['archive' => $archive];
      $required = ['archive'];
      $multipart = true;
    } elseif (in_array($name, ['site-transfers.imports.run', 'site-transfers.imports.step'], true)) {
      $fields = ['site_name' => $s, 'site_handle' => $s, 'site_domain' => $s];
      $required = $name === 'site-transfers.imports.run' ? ['site_name'] : [];
    } elseif ($name === 'jobs.store') {
    $fields = ['job_key' => $s, 'confirmed' => $b];
    $required = ['job_key'];
    } elseif ($name === 'jobs.transition') {
    $fields = ['action' => ['type' => 'string', 'enum' => ['pause', 'resume', 'cancel']]];
    $required = ['action'];
    } elseif ($name === 'jobs.automation') {
    $fields = ['job_key' => $s, 'confirmed' => ['type' => 'boolean', 'const' => true], 'automatic' => $b];
    $required = ['confirmed'];
    } elseif ($name === 'system.settings.update') {
      $fields = ['section' => ['type' => 'string', 'enum' => ['general', 'project', 'privacy', 'logging']], 'project_name' => $s, 'project_tagline' => $s,
        'default_locale' => $s, 'timezone' => $s, 'admin_listing_per_page' => $i, 'visitor_consent_banner_enabled' => $b,
        'log_format' => ['type' => 'string', 'enum' => ['compact', 'full']]];
        $required = ['section'];
    } elseif ($name === 'system.settings.mail.update') {
      $fields = ['section' => ['type' => 'string', 'enum' => ['mail', 'mail_mode', 'mail_custom']], 'cms_mail_mode' => ['type' => 'string', 'enum' => ['env', 'custom']],
        'cms_mail_mailer' => ['type' => 'string', 'enum' => ['smtp', 'sendmail', 'log', 'array']], 'cms_mail_host' => $s, 'cms_mail_port' => $i,
        'cms_mail_encryption' => ['type' => 'string', 'enum' => ['', 'tls', 'ssl']], 'cms_mail_username' => ['type' => 'string', 'writeOnly' => true],
        'cms_mail_password' => ['type' => 'string', 'writeOnly' => true], 'cms_mail_clear_password' => $b, 'cms_mail_from_address' => $s,
        'cms_mail_from_name' => $s, 'cms_mail_reply_to_address' => $s, 'cms_mail_timeout' => $i];
        $required = ['section'];
    } elseif ($name === 'system.settings.mail.test') {
    $fields = ['recipient_email' => ['type' => 'string', 'format' => 'email']];
    $required = ['recipient_email'];
    } elseif ($name === 'system.settings.mail.verification.update') {
      $fields = ['locale' => $s, 'intent' => ['type' => 'string', 'enum' => ['save', 'preview', 'reset']]];
      foreach (VerificationEmailTemplates::FIELDS as $field) {
      $fields[$field] = $s;
      }
      $required = ['locale', 'intent'];
    } elseif ($name === 'system.settings.mcp.update') {
      $fields = ['mcp_enabled' => $b, 'manage_mcp_scopes' => $b, 'mcp_scopes' => ['type' => 'array', 'items' => $s]];
      $required = ['mcp_enabled'];
    } elseif ($name === 'system.settings.security.update') {
      $fields = ['mode' => ['type' => 'string', 'enum' => ['custom', 'defaults']]];
      foreach (RequestSecuritySettings::DEFINITIONS as $field => $definition) {
      $fields[$field] = ['type' => 'integer', 'minimum' => 1, 'maximum' => $definition['max']];
      }
      $required = ['mode'];
    } elseif ($name === 'system.icons.update') {
      $fields = ['label' => $s, 'categories' => $s, 'contexts' => $s, 'keywords' => $s, 'is_active' => $b, 'sort_order' => $i];
      $required = ['label', 'sort_order'];
    } elseif ($name === 'system.plugins.appearance.update') {
      $fields = ['sidebar_icon' => ['type' => ['string', 'null']], 'origin' => ['type' => 'string', 'enum' => ['settings', 'details']], 'site_id' => $i];
      $required = ['origin'];
    } elseif ($name === 'system.backups.store') {
      $fields = ['retention_mode' => ['type' => 'string', 'enum' => ['policy', 'never', 'expires']], 'is_protected' => $b, 'expires_at' => ['type' => ['string', 'null'], 'format' => 'date-time']];
    } elseif ($name === 'system.backups.restore') {
      $fields = ['acknowledge_restore_risk' => ['type' => 'boolean', 'const' => true], 'expected_checksum' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$']];
      $required = ['acknowledge_restore_risk', 'expected_checksum'];
    } elseif ($name === 'system.backups.destroy') {
    $fields = ['force_running' => $b];
    }
    if ($fields === []) {
    return null;
    }

    return ['required' => $required !== [], 'content' => [$multipart ? 'multipart/form-data' : 'application/json' => [
      'schema' => ['type' => 'object', 'properties' => $fields, 'required' => $required]]]];
  }
}
