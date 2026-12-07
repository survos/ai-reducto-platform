<?php

declare(strict_types=1);

namespace Survos\Ai\Reducto\Result;

/** The kinds of block Reducto Parse reports. */
enum BlockType: string
{
    case Header = 'Header';
    case Footer = 'Footer';
    case Title = 'Title';
    case SectionHeader = 'Section Header';
    case PageNumber = 'Page Number';
    case ListItem = 'List Item';
    case Figure = 'Figure';
    case Table = 'Table';
    case KeyValue = 'Key Value';
    case Text = 'Text';
    case Comment = 'Comment';
    case Signature = 'Signature';
    /** A type this enum does not know yet; {@see Block::$rawType} keeps Reducto's own word. */
    case Other = 'Other';

    /** Whether the block's content is Reducto's description of the page rather than text read from it. */
    public function isDescribed(): bool
    {
        return self::Figure === $this;
    }
}
