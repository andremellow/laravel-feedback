<?php

namespace Andremellow\Feedback;

use Andremellow\Feedback\Actions\ForgetSubject;
use Andremellow\Feedback\Data\PanelItem;
use Andremellow\Feedback\Support\PanelNavigation;

/** What the app may ask of the package. */
final readonly class Feedback
{
    public function __construct(private ForgetSubject $forget, private PanelNavigation $navigation) {}

    /** Call it when an account is removed. It may run inside the app's own transaction. */
    public function forget(int|string $subjectId): void
    {
        $this->forget->handle((string) $subjectId);
    }

    /**
     * The screens of the panel, for the menu of the app.
     *
     * @return list<PanelItem>
     */
    public function panelItems(): array
    {
        return $this->navigation->items();
    }
}
