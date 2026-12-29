<?php

namespace App\Concerns;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

trait BuildsMarkdownLinks
{
    /**
     * Build a line of an e-mail that is a link on purpose. The mail templates read every value that is put in them as plain text, so the brackets of a
     * link written in a string would show up as they are. The line is given as HTML that is already safe, and the text of the link, which may come from
     * someone else, loses its line breaks and has the characters that would end the link escaped.
     *
     * @param string $text what the reader sees as the link
     * @param string $url where it goes
     *
     * @return \Illuminate\Support\HtmlString
     */
    protected function markdownLink(string $text, string $url): HtmlString
    {
        $text = strtr(Str::squish($text), ['\\' => '\\\\', '[' => '\[', ']' => '\]']);

        return new HtmlString('['.$text.']('.$url.')');
    }
}
