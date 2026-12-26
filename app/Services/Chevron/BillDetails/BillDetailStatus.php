<?php

namespace App\Services\Chevron\BillDetails;

/**
 * What the export decided about one bill block read from a file (context/plans/046, section 4.1).
 * Only a Ready block is written by the import.
 */
enum BillDetailStatus: string
{
    case Ready = 'READY';
    case NoDbBill = 'NO_DB_BILL';
    case Ambiguous = 'AMBIGUOUS';
    case LinesNeTotal = 'LINES_NE_TOTAL';
    case NetAboveFile = 'NET_ABOVE_FILE';
    case DeductionTooBig = 'DEDUCTION_TOO_BIG';
    case SameAsOtherFile = 'SAME_AS_OTHER_FILE';
    case OtherFileUsed = 'OTHER_FILE_USED';
    case FilesDiffer = 'FILES_DIFFER';
    case NoParticularTable = 'NO_PARTICULAR_TABLE';
    case HeadMissing = 'HEAD_MISSING';
    case DetailsExist = 'DETAILS_EXIST';
    case FileUnreadable = 'FILE_UNREADABLE';

    // The NewBills sheet only (phase 5).
    case NewBill = 'NEW_BILL';
    case InOtherBill = 'IN_OTHER_BILL';
    case NumberTaken = 'NUMBER_TAKEN';
    case FileNameDiffers = 'FILE_NAME_DIFFERS';

    /**
     * The reason in plain words, for the Problems sheet.
     */
    public function reason(): string
    {
        return match ($this) {
            self::Ready             => 'Lines add up and match the saved bill.',
            self::NoDbBill          => 'The file has a bill that the database does not have. See the NewBills sheet.',
            self::Ambiguous         => 'Several database bills fit this number and the amount does not pick one.',
            self::LinesNeTotal      => 'The lines do not add up to the total written in the file.',
            self::NetAboveFile      => 'The saved amount is bigger than the file. The statement may have added another bill to it.',
            self::DeductionTooBig   => 'The gap between the file and the saved amount is over the limit.',
            self::SameAsOtherFile   => 'Another file for this bill has the same amounts, and that file is the one used.',
            self::OtherFileUsed     => 'Another file for this bill explains the saved amount to the paisa, and that file is the one used.',
            self::FilesDiffer       => 'Files for this bill give different amounts and none explains the saved amount to the paisa.',
            self::NoParticularTable => 'No line with an amount was found under PARTICULAR.',
            self::HeadMissing       => 'A line has no expense head and no category was given in the Heads sheet.',
            self::DetailsExist      => 'The bill already has lines in the database.',
            self::FileUnreadable    => 'The file could not be opened.',
            self::NewBill           => 'The database lacks this bill. The import creates it. See the NewBills sheet.',
            self::InOtherBill       => 'The amount looks already billed in another bill of the same file.',
            self::NumberTaken       => 'The database already has a bill with this number.',
            self::FileNameDiffers   => 'The file name and the bill inside have different numbers.',
        };
    }

    public function isReady(): bool
    {
        return $this === self::Ready;
    }

    /**
     * Whether the lines of the block go to its bill. Amounts that do not agree do not keep the lines out: the upload
     * then leaves the saved amount as it is (context/plans/078, D7).
     */
    public function hasLinesToWrite(): bool
    {
        return in_array($this, [self::Ready, self::DeductionTooBig, self::NetAboveFile, self::LinesNeTotal], true);
    }

    /**
     * Whether a person has to look at it. A block that another file already covers is not a problem.
     */
    public function isProblem(): bool
    {
        return ! in_array($this, [self::Ready, self::NewBill, self::SameAsOtherFile, self::OtherFileUsed, self::InOtherBill], true);
    }
}
