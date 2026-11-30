<?php

namespace App\Enums;

/**
 * Feature flags a subscription plan can grant. Stored in subscription_plans.features.
 */
enum PlanFeature: string
{
    case ExcelImport = 'excel_import';
    case PdfReports = 'pdf_reports';
    case QuestionImages = 'question_images';
    case Analytics = 'analytics';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::ExcelImport => 'Excel import / export',
            self::PdfReports => 'PDF reports',
            self::QuestionImages => 'Question images',
            self::Analytics => 'Advanced analytics',
        };
    }
}
