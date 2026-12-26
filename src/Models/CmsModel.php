<?php

namespace WebBlocks\Cms\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use WebBlocks\Cms\Support\Database\CmsTable;
use WebBlocks\Cms\Support\Relational\DocumentFields;
use WebBlocks\Cms\Support\Relational\PersistentDocuments;
use WebBlocks\Cms\Support\Relational\PersistentFields;
use WebBlocks\Cms\Support\Relational\RelationalDocuments;
use WebBlocks\Cms\Support\Relational\SettingDefinitions;
use WebBlocks\Cms\Support\Relational\StructuredSettings;
use WebBlocks\Cms\Support\Relational\TokenRelations;
use WebBlocks\Cms\Support\Revisions\RevisionGraphStore;
use WebBlocks\Cms\Support\Revisions\RevisionRetention;

abstract class CmsModel extends Model
{
  private bool $joinsCreationTransaction = false;

  private array $pendingRelationalValues = [];

  private array $pendingPersistentValues = [];

  private array $persistentOriginals = [];

  private array $persistentChanges = [];

  private bool $persistentPrimed = false;

  private array $pendingStructuredValues = [];

  private array $relationalValueCache = [];

  private bool $structuredSettingsPrimed = false;

  public function setAttribute($key, $value)
  {
    if (! isset($this->documentAttributeNames()[$key])) {
      unset($this->relationalValueCache[$key]);

      return parent::setAttribute($key, $value);
    }
    $retired = is_string($key) && app(PersistentDocuments::class)->retired($this, $key);
    if ($retired && ! array_key_exists($key, $this->persistentOriginals)) {
      $this->persistentOriginals[$key] = $this->exists ? $this->getAttribute($key) : null;
    }
    parent::setAttribute($key, $value);
    if (in_array($key, PersistentFields::attributes($this), true) && app(PersistentDocuments::class)->available()) {
      $this->pendingPersistentValues[$key] = parent::getAttribute($key);
      $this->persistentPrimed = false;
    }
    unset($this->relationalValueCache[$key]);
    if (in_array($key, SettingDefinitions::attributes($this), true) && app(StructuredSettings::class)->available()) {
      $this->structuredSettingsPrimed = false;
      $this->pendingStructuredValues[$key] = $this instanceof Block ? $value : parent::getAttribute($key);
    }
    if (is_string($key) && DocumentFields::for($this, $key) !== null) {
      $definition = DocumentFields::for($this, $key);
      if (app(RelationalDocuments::class)->available($definition)) {
        $this->pendingRelationalValues[$key] = $this instanceof Block
          ? app(RelationalDocuments::class)->decoded($value) : $value;
      }
    } elseif ($this instanceof CmsApiToken && isset(TokenRelations::LISTS[$key]) && app(TokenRelations::class)->available($key)) {
      $this->pendingRelationalValues[$key] = $value;
    }

    if ($retired) {
      unset($this->attributes[$key]);
    }

    return $this;
  }

  public function getAttribute($key)
  {
    if (array_key_exists($key, $this->pendingPersistentValues)) {
      return $this->pendingPersistentValues[$key];
    }
    if (array_key_exists($key, $this->pendingStructuredValues)) {
      return $this->pendingStructuredValues[$key];
    }
    if (array_key_exists($key, $this->pendingRelationalValues)) {
      return $this->relationalCompatibleValue($key, $this->pendingRelationalValues[$key]);
    }
    if ($this instanceof SystemUpdateRequest && $key === 'result' && ! app(PersistentDocuments::class)->retired($this, $key)) {
      return parent::getAttribute($key);
    }
    if (array_key_exists($key, $this->relationalValueCache)) {
      return $this->relationalValueCache[$key];
    }
    if (! isset($this->documentAttributeNames()[$key])) {
      return parent::getAttribute($key);
    }
    $value = parent::getAttribute($key);
    if (! $this->persistentPrimed && in_array($key, PersistentFields::attributes($this), true)) {
      [$found, $canonical] = app(PersistentDocuments::class)->read($this, $key);
      if ($found) {
        $definition = DocumentFields::for($this, $key);
        if ($definition !== null) {
          $canonical = app(RelationalDocuments::class)->read($this, $definition, $canonical);
        } elseif ($this instanceof CmsApiToken) {
          $canonical = app(TokenRelations::class)->read($this, $key, $canonical);
        }

        return $this->relationalValueCache[$key] = $canonical;
      }
    }
    if (! $this->structuredSettingsPrimed && in_array($key, SettingDefinitions::attributes($this), true)) {
      [$found, $canonical] = app(StructuredSettings::class)->read($this, $key);
      if ($found) {
        return $this->relationalValueCache[$key] = $canonical;
      }
    }
    $definition = is_string($key) ? DocumentFields::for($this, $key) : null;
    if ($definition !== null) {
      $legacy = $this instanceof Block ? app(RelationalDocuments::class)->decoded($value) : $value;
      $value = app(RelationalDocuments::class)->read($this, $definition, $legacy);

      return $this->relationalValueCache[$key] = $this->relationalCompatibleValue($key, $value);
    }
    if ($this instanceof CmsApiToken && isset(TokenRelations::LISTS[$key])) {
      return $this->relationalValueCache[$key] = app(TokenRelations::class)->read($this, $key, $value);
    }

    return $value;
  }

  /** Pure code metadata; never contains a database answer or model value. */
  private function documentAttributeNames(): array
  {
    static $byClass = [];

    return $byClass[static::class] ??= array_fill_keys(array_unique([
      ...PersistentFields::attributes($this), ...SettingDefinitions::attributes($this),
      ...($this instanceof Page || $this instanceof Block ? ['settings'] : []),
      ...($this instanceof Site ? ['notification_settings'] : []),
      ...($this instanceof CmsApiToken ? array_keys(TokenRelations::LISTS) : []),
    ]), true);
  }

  private function relationalCompatibleValue(string $key, mixed $value): mixed
  {
    return $this instanceof Block && $key === 'settings' && is_array($value) && ! is_array($this->attributes[$key] ?? null)
      ? json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) : $value;
  }

  /** @internal Bulk callers propagate failure so the enclosing transaction rolls back. */
  public function createInTransaction(): bool
  {
    if ($this->exists || $this->getConnection()->transactionLevel() === 0) {
      throw new \LogicException('Bulk creation requires a new model and an enclosing transaction.');
    }
    $this->joinsCreationTransaction = true;
    try {
      return $this->save();
    } finally {
      $this->joinsCreationTransaction = false;
    }
  }

  public function save(array $options = [])
  {
    // PersistentDocuments caches schema discovery, not record values. DDL and
    // restore paths invalidate it explicitly; a row save does not change it.
    if (PersistentFields::attributes($this) === [] && ! ($this instanceof Page || $this instanceof Block || $this instanceof Site || $this instanceof CmsApiToken || $this instanceof EmbeddedApplication)) {
      return parent::save($options);
    }

    $joiningCreation = $this->joinsCreationTransaction && ! $this->exists && $this->getConnection()->transactionLevel() > 0;
    $options['joiningCreation'] = $joiningCreation;
    $persist = function () use ($options) {
      $locked = $this->exists
        ? $this->newQueryWithoutScopes()->whereKey($this->getKey())->lockForUpdate()->first() : null;
      // Refresh rollback copies from the authoritative values before every write.
      foreach (array_unique(['settings', 'notification_settings', ...array_keys(TokenRelations::LISTS), ...SettingDefinitions::attributes($this), ...PersistentFields::attributes($this)]) as $key) {
        if ((array_key_exists($key, $this->getAttributes()) || app(PersistentDocuments::class)->retired($this, $key)) && (DocumentFields::for($this, $key) !== null || ($this instanceof CmsApiToken && isset(TokenRelations::LISTS[$key])) || in_array($key, SettingDefinitions::attributes($this), true) || in_array($key, PersistentFields::attributes($this), true))) {
          $value = $locked !== null && ! array_key_exists($key, $this->pendingRelationalValues) && ! array_key_exists($key, $this->pendingStructuredValues) && ! array_key_exists($key, $this->pendingPersistentValues) && ! $this->isDirty($key)
            ? $locked->getAttribute($key) : $this->getAttribute($key);
          if ($this instanceof Block && is_array($value)) {
            $value = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
          }
          $this->setAttribute($key, $value);
        }
      }

      $options['structuredCreationVersion'] = $options['joiningCreation'] && $this instanceof Block
        ? app(StructuredSettings::class)->writeVersion() : null;
      $options['existingSettingsOwner'] = $locked !== null;

      return parent::save($options);
    };

    return $joiningCreation
      ? $persist() : $this->getConnection()->transaction($persist);
  }

  public function delete()
  {
    if ($this->exists && ($this instanceof Page || $this instanceof SharedSlot || $this instanceof Site)
      && app(RevisionGraphStore::class)->available()) {
      return app(RevisionRetention::class)->deleteOwner($this, fn () => parent::delete());
    }

    return parent::delete();
  }

  protected function finishSave(array $options)
  {
    $unchangedStructured = [];
    if ($options['existingSettingsOwner'] ?? false) {
      foreach ($this->pendingStructuredValues as $key => $value) {
        if (app(PersistentDocuments::class)->retired($this, $key)
          && app(StructuredSettings::class)->unchanged($this, $key, $value)) {
          $unchangedStructured[$key] = true;
        }
      }
    }
    foreach ($this->pendingRelationalValues as $key => $value) {
      $definition = DocumentFields::for($this, $key);
      if ($definition !== null) {
        app(RelationalDocuments::class)->write($this, $definition, $value);
      } elseif ($this instanceof CmsApiToken) {
        app(TokenRelations::class)->write($this, $key, $value);
      }
    }
    foreach ($this->pendingStructuredValues as $key => $value) {
      if (! isset($unchangedStructured[$key])) {
        app(StructuredSettings::class)->write($this, $key, $value, $options['structuredCreationVersion'] ?? null);
      }
    }
    foreach ($this->pendingPersistentValues as $key => $value) {
      $unchangedMeta = ($options['existingSettingsOwner'] ?? false) && $key === 'meta'
        && app(PersistentDocuments::class)->retired($this, $key)
        && app(PersistentDocuments::class)->unchangedMeta($this, $value);
      if (! $unchangedMeta) {
        app(PersistentDocuments::class)->write($this, $key, $value, newOwner: $options['joiningCreation'] ?? false);
      }
      if ($key === 'snapshot' && is_array($value)) {
        $this->attributes['snapshot_bytes'] = strlen(json_encode($value, JSON_THROW_ON_ERROR));
        $this->getConnection()->table($this->getTable())->where($this->getKeyName(), $this->getKey())->update(['snapshot_bytes' => $this->attributes['snapshot_bytes']]);
      }
    }
    if ($this->wasRecentlyCreated && app(PersistentDocuments::class)->available()) {
      foreach (PersistentFields::attributes($this) as $key) {
        if (! array_key_exists($key, $this->pendingPersistentValues)) {
          [$exists] = app(PersistentDocuments::class)->read($this, $key);
          if (! $exists) {
            app(PersistentDocuments::class)->write($this, $key, parent::getAttribute($key));
          }
        }
      }
    }
    $this->persistentChanges = [];
    foreach ($this->pendingPersistentValues + $this->pendingStructuredValues as $key => $value) {
      if (array_key_exists($key, $this->persistentOriginals) && $this->persistentOriginals[$key] !== $value) {
        $this->persistentChanges[] = $key;
      }
      $this->persistentOriginals[$key] = $value;
    }
    $this->pendingPersistentValues = [];
    $this->persistentPrimed = false;
    if ($this->wasRecentlyCreated && SettingDefinitions::attributes($this) !== []) {
      app(StructuredSettings::class)->captureDefaults($this, array_keys($this->pendingStructuredValues));
    }
    $this->structuredSettingsPrimed = false;
    $this->pendingStructuredValues = [];
    $this->pendingRelationalValues = [];
    $this->relationalValueCache = [];
    parent::finishSave($options);
  }

  public function setRawAttributes(array $attributes, $sync = false)
  {
    $this->persistentPrimed = false;
    $this->pendingPersistentValues = [];
    $this->persistentOriginals = [];
    $this->persistentChanges = [];
    $this->structuredSettingsPrimed = false;
    $this->relationalValueCache = [];
    $this->pendingRelationalValues = [];
    $this->pendingStructuredValues = [];

    return parent::setRawAttributes($attributes, $sync);
  }

  public function serializedSettings(): ?string
  {
    $value = $this->getAttribute('settings');

    return is_array($value) ? json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) : $value;
  }

  public function attributesToArray()
  {
    $attributes = parent::attributesToArray();
    foreach (array_unique(['settings', 'notification_settings', ...array_keys(TokenRelations::LISTS), ...SettingDefinitions::attributes($this), ...PersistentFields::attributes($this)]) as $key) {
      if (in_array($key, $this->getHidden(), true) || ($this->getVisible() !== [] && ! in_array($key, $this->getVisible(), true))) {
        continue;
      }
      if ((array_key_exists($key, $attributes) || ($this->exists && app(PersistentDocuments::class)->retired($this, $key))) && (DocumentFields::for($this, $key) !== null || ($this instanceof CmsApiToken && isset(TokenRelations::LISTS[$key])) || in_array($key, SettingDefinitions::attributes($this), true) || in_array($key, PersistentFields::attributes($this), true))) {
        $attributes[$key] = $this->getAttribute($key);
      }
    }

    return $attributes;
  }

  public function portableAttributes(): array
  {
    $attributes = $this->getAttributes();
    foreach (array_unique(['settings', 'notification_settings', ...SettingDefinitions::attributes($this), ...PersistentFields::attributes($this)]) as $key) {
      if ((DocumentFields::for($this, $key) !== null || in_array($key, SettingDefinitions::attributes($this), true) || in_array($key, PersistentFields::attributes($this), true)) && (array_key_exists($key, $attributes) || app(PersistentDocuments::class)->retired($this, $key))) {
        $value = $this->getAttribute($key);
        $attributes[$key] = is_array($value) ? json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) : $value;
      }
    }

    return $attributes;
  }

  public function scopeWhereRuntimeSetting($query, string $path, mixed $value)
  {
    return app(RelationalDocuments::class)->where($query, DocumentFields::for($this, 'settings'), $path, $value);
  }

  public function scopeWhereRuntimeSettingNull($query, string $path)
  {
    return app(RelationalDocuments::class)->where($query, DocumentFields::for($this, 'settings'), $path, null, true);
  }

  public function structuredSettingsPrimed(): bool
  {
    return $this->structuredSettingsPrimed;
  }

  public function markStructuredSettingsPrimed(): void
  {
    $this->structuredSettingsPrimed = true;
  }

  public function seedRelationalValue(string $attribute, mixed $value): void
  {
    $this->relationalValueCache[$attribute] = $value;
    $this->persistentOriginals[$attribute] ??= $value;
  }

  public function newCollection(array $models = []): Collection
  {
    $collection = parent::newCollection($models);
    if (SettingDefinitions::attributes($this) !== []) {
      app(StructuredSettings::class)->prime($collection);
    }

    if (PersistentFields::attributes($this) !== []) {
      app(PersistentDocuments::class)->prime($collection);
    }

    return $collection;
  }

  public function persistentDocumentsPrimed(): bool
  {
    return $this->persistentPrimed;
  }

  public function markPersistentDocumentsPrimed(): void
  {
    $this->persistentPrimed = true;
  }

  public function isDirty($attributes = null)
  {
    $keys = $attributes === null ? null : (array) $attributes;
    foreach ($this->pendingPersistentValues + $this->pendingStructuredValues as $key => $value) {
      if (($keys === null || in_array($key, $keys, true)) && array_key_exists($key, $this->persistentOriginals) && $value !== $this->persistentOriginals[$key]) {
        return true;
      }
    }

    return $attributes === null ? parent::isDirty() : parent::isDirty($attributes);
  }

  public function wasChanged($attributes = null)
  {
    return ($attributes === null ? $this->persistentChanges !== [] : array_intersect((array) $attributes, $this->persistentChanges) !== []) || ($attributes === null ? parent::wasChanged() : parent::wasChanged($attributes));
  }

  public function getRawOriginal($key = null, $default = null)
  {
    if (is_string($key) && app(PersistentDocuments::class)->retired($this, $key)) {
      $value = array_key_exists($key, $this->persistentOriginals) ? $this->persistentOriginals[$key] : $this->getAttribute($key);

      return is_array($value) ? json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) : $value;
    }

    return parent::getRawOriginal($key, $default);
  }

  public function getTable()
  {
    return CmsTable::name(parent::getTable());
  }
}
