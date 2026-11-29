<?php

namespace Database\Seeders;

use App\Enums\DocumentType;
use App\Models\DocumentTemplate;
use App\Models\DocumentTemplateVersion;
use Illuminate\Database\Seeder;

class DocumentTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $today = now('Asia/Kolkata')->toDateString();

        foreach (DocumentType::cases() as $type) {
            $template = DocumentTemplate::firstOrCreate(
                ['code' => $type->value],
                [
                    'name' => $type->label(),
                    'document_type' => $type->value,
                    'paper_size' => $type->paperSize(),
                    'orientation' => $type->orientation(),
                    'current_version' => 1,
                    'header_text' => 'Sri Shiridi Sai Driving School',
                    'footer_text' => 'Official Driving School Record',
                    'body_intro' => null,
                    'effective_date' => $today,
                    'is_active' => true,
                ]
            );

            DocumentTemplateVersion::firstOrCreate(
                [
                    'document_template_id' => $template->id,
                    'version_number' => 1,
                ],
                [
                    'name' => $template->name,
                    'paper_size' => $template->paper_size,
                    'orientation' => $template->orientation,
                    'header_text' => $template->header_text,
                    'footer_text' => $template->footer_text,
                    'body_intro' => $template->body_intro,
                    'effective_date' => $template->effective_date,
                    'change_reason' => 'Initial Milestone 7 baseline template',
                    'created_at' => now(),
                ]
            );
        }
    }
}
