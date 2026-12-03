<?php

namespace WCML\Entities\PerLanguage;

interface RowAdapter {

	public function rows( int $entityId ): array;

	public function copyRowIdOf( int $originalRowId, string $language ): ?int;

	public function originalRowIdOf( int $rowId ): ?int;

	public function linkCopyRow( int $originalRowId, int $copyRowId, string $language ): void;

	public function createRow( int $entityId, array $fields ): int;

	public function updateRow( int $rowId, array $fields ): void;

	public function deleteRow( int $rowId ): void;

	public function flush( int $entityId ): void;
}
