<?php

namespace Alpayklncrsln\RuleSchema\Concerns;

use Alpayklncrsln\RuleSchema\Interfaces\MimeEnumInterface;
use Illuminate\Validation\Rules\Dimensions;

/**
 * Shared rule methods. Used by both Rule and the typed builders.
 */
trait FileRules
{
    public function file(bool $check = true, ?string $message = null): static
    {
        $this->rule['file'] = $check;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function image(bool $check = true, ?string $message = null): static
    {
        $this->rule['image'] = $check;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function mimes(?string $message = null, MimeEnumInterface|string ...$mimes): static
    {
        $this->rule['mimes'] = implode(',', array_map(
            fn ($mime) => is_string($mime) ? $mime : $mime->getValue(),
            $mimes
        ));

        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function mimetypes(?string $message = null, string|MimeEnumInterface ...$mimetypes): static
    {
        $this->rule['mimetypes'] = implode(',', array_map(
            fn ($mimeType) => is_string($mimeType) ? $mimeType : $mimeType->getValue(),
            $mimetypes
        ));

        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function mimeAndMimetypes(?string $message = null, MimeEnumInterface ...$mimes): static
    {
        $this->mimes($message, ...array_map(fn ($mime) => $mime->getValue(), $mimes));
        $this->mimetypes($message, ...array_map(fn ($mime) => $mime->type(), $mimes));

        return $this;
    }

    /** The file name must end in one of the extensions. Pair it with mimes(), which checks the content. */
    public function extensions(array $extensions, ?string $message = null): static
    {
        $this->rule['extensions'] = array_map(fn (string $extension) => ltrim($extension, '.'), $extensions);
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function dimensions(string|Dimensions $value, ?string $message = null): static
    {
        $this->rule['dimensions'] = $value;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function dimensionsImageWidthHeight(int $width, int $height, ?string $message = null): static
    {
        $this->image();
        $this->dimensions('width='.$width.',height='.$height);
        $this->setMessage('dimensions', $message);

        return $this;
    }

    public function dimensionsImageMinWidthMinHeight(int $minWidth, int $minHeight, ?string $message = null): static
    {
        $this->image();
        $this->dimensions('min_width='.$minWidth.',min_height='.$minHeight);
        $this->setMessage('dimensions', $message);

        return $this;
    }
}
