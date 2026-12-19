<?php

namespace Alpayklncrsln\RuleSchema;

use Alpayklncrsln\RuleSchema\Enums\AudioMime;
use Alpayklncrsln\RuleSchema\Enums\FileMime;
use Alpayklncrsln\RuleSchema\Enums\ImageMime;

class FileRuleBuilder extends BaseRuleBuilder
{
    use Concerns\FileRules;
    use Concerns\SizeRules;

    public function __construct(string $attribute = '')
    {
        parent::__construct($attribute);
        $this->file();
    }

    public function audioOnly(?string $message = null): self
    {
        $this->mimes($message, ...AudioMime::cases());

        return $this;
    }

    public function imageOnly(?string $message = null): self
    {
        $this->mimes($message, ...ImageMime::cases());

        return $this;
    }

    public function documentOnly(?string $message = null): self
    {
        $this->mimes($message,
            FileMime::PDF,
            FileMime::DOC,
            FileMime::DOCX,
            FileMime::XLS,
            FileMime::XLSX,
            FileMime::PPT,
            FileMime::PPTX,
            FileMime::TXT,
            FileMime::RTF
        );

        return $this;
    }

    public function archiveOnly(?string $message = null): self
    {
        $this->mimes($message,
            FileMime::ZIP,
            FileMime::TAR,
            FileMime::GZ,
            FileMime::RAR,
            FileMime::_7Z
        );

        return $this;
    }
}
