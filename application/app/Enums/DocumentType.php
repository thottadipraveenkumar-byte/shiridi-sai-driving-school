<?php

namespace App\Enums;

enum DocumentType: string
{
    case Form14 = 'form_14';
    case AdmissionForm = 'admission_form';
    case AttendanceReport = 'attendance_report';
    case TrainingReport = 'training_report';
    case Invoice = 'invoice';
    case FinalPaymentSummary = 'final_payment_summary';
    case CompletionCertificate = 'completion_certificate';

    public function label(): string
    {
        return match ($this) {
            self::Form14 => 'Form-14',
            self::AdmissionForm => 'Admission Form',
            self::AttendanceReport => 'Attendance Report',
            self::TrainingReport => 'Training Report',
            self::Invoice => 'Invoice',
            self::FinalPaymentSummary => 'Final Payment Summary',
            self::CompletionCertificate => 'Completion Certificate',
        };
    }

    public function paperSize(): string
    {
        return match ($this) {
            self::Invoice, self::FinalPaymentSummary => 'a5',
            default => 'a4',
        };
    }

    public function orientation(): string
    {
        return match ($this) {
            self::Invoice, self::FinalPaymentSummary, self::CompletionCertificate => 'landscape',
            default => 'portrait',
        };
    }

    public function bladeView(): string
    {
        return match ($this) {
            self::Form14 => 'pdf.documents.form_14',
            self::AdmissionForm => 'pdf.documents.admission_form',
            self::AttendanceReport => 'pdf.documents.attendance_report',
            self::TrainingReport => 'pdf.documents.training_report',
            self::Invoice => 'pdf.documents.invoice',
            self::FinalPaymentSummary => 'pdf.documents.final_payment_summary',
            self::CompletionCertificate => 'pdf.documents.completion_certificate',
        };
    }
}
