<?php

namespace App\Services\Docx\Data;

enum StoryType: string
{
    case Body = 'body';
    case Header = 'header';
    case Footer = 'footer';
}
