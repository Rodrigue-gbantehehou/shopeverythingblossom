<?php

namespace App\Entity\Trait;

/** For an entity with a $translations collection holding one entry per language. */
trait ReplacesTranslations
{
    /**
     * A language already there is updated in place. Removing it and adding it again in one save breaks its unique key,
     * because Doctrine inserts before it deletes.
     */
    public function replaceTranslations(iterable $translations): self
    {
        $left = [];
        foreach ($this->translations as $translation) $left[$translation->getLocale()] = $translation;
        foreach ($translations as $new) {
            $existing = $left[$new->getLocale()] ?? null;
            unset($left[$new->getLocale()]);
            $existing === null ? $this->addTranslation($new) : $existing->copyFrom($new);
        }
        foreach ($left as $removed) $this->translations->removeElement($removed);

        return $this;
    }
}
