<?php

declare(strict_types=1);

namespace Cosiana\Filters;

class AuditLogFilter extends AbstractFilter
{
    public function __construct(
        public readonly ?string $action = null,
        public readonly ?string $entity = null,
        public readonly ?int    $entityId = null,
        public readonly ?string $orderby = null,
        public readonly ?string $order = null,
    ) {
    }

    public function toQueryArgs(): array
    {
        $args = $this->buildBaseArgs(
            $this->orderby,
            $this->order,
            null,
        );

        if ($this->action !== null && $this->action !== '') {
            $args['where']['action'] = $this->action;
        }

        if ($this->entity !== null && $this->entity !== '') {
            $args['where']['entity'] = $this->entity;
        }

        if ($this->entityId !== null) {
            $args['where']['entity_id'] = $this->entityId;
        }

        return $args;
    }
}
