<?php

namespace App\Services\Projects;

use App\Enums\TaskStatus;
use App\Enums\TicketPriority;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Exception as ReaderException;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * The Excel template for planning a project, and the reader for filled-in copies.
 *
 * Sheets are found by name in any supported language, and columns by position,
 * so a template downloaded in Khmer can be uploaded by someone using English.
 */
class ProjectSpreadsheet
{
    /**
     * The rows of the Project sheet, in order: field key => English label.
     *
     * @var array<string, string>
     */
    public const array ProjectFields = [
        'name' => 'Project name',
        'description' => 'Description',
        'start_date' => 'Start date',
        'due_date' => 'Due date',
        'color' => 'Colour',
        'owner' => 'Owner email',
    ];

    /**
     * The columns of the Milestones sheet, in order: field key => English header.
     *
     * @var array<string, string>
     */
    public const array MilestoneColumns = [
        'name' => 'Milestone',
        'due_date' => 'Due date',
        'description' => 'Description',
    ];

    /**
     * The columns of the Tasks sheet, in order: field key => English header.
     *
     * @var array<string, string>
     */
    public const array TaskColumns = [
        'title' => 'Task',
        'milestone' => 'Milestone',
        'status' => 'Status',
        'priority' => 'Priority',
        'assignee' => 'Assignee email',
        'story_points' => 'Story points',
        'planned_hours' => 'Planned hours',
        'remaining_hours' => 'Remaining hours',
        'due_date' => 'Due date',
        'description' => 'Description',
    ];

    /**
     * The number of rows that get dropdowns and date formats in the template.
     */
    private const int TemplateRows = 500;

    /**
     * Build the template. For an existing project the Project sheet is left out
     * and its milestones are listed, so new tasks can be added to them.
     *
     * @param  Collection<int, User>  $people  The people tasks can be assigned to.
     */
    public function template(?Project $project, Collection $people): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()->setCreator(config('app.name'))->setTitle($project ? __('Tasks for :project', ['project' => $project->name]) : __('New project'));

        $this->instructionsSheet($spreadsheet->getActiveSheet(), $project);

        if ($project === null) {
            $this->projectSheet($spreadsheet->createSheet(), $people);
        }

        $milestones = $this->milestonesSheet($spreadsheet->createSheet(), $project);
        $lists = $this->listsSheet($spreadsheet->createSheet(), $people);
        $this->tasksSheet($spreadsheet->createSheet(), $milestones, $lists);

        $spreadsheet->setActiveSheetIndex($spreadsheet->getIndex($spreadsheet->getSheetByName(__('Tasks'))));

        return $spreadsheet;
    }

    /**
     * Read a filled-in template. Empty rows are skipped; every row keeps its spreadsheet row number for error messages.
     *
     * @return array{project: ?array<string, ?string>, milestones: list<array<string, ?string>>, tasks: list<array<string, ?string>>}
     *
     * @throws InvalidSpreadsheetException
     */
    public function read(string $path): array
    {
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($path);
        } catch (ReaderException|Throwable) {
            throw new InvalidSpreadsheetException(__('The file could not be read. Upload an Excel (.xlsx) file made from the template.'));
        }

        $milestones = $this->sheet($spreadsheet, 'Milestones');
        $tasks = $this->sheet($spreadsheet, 'Tasks');

        if ($milestones === null && $tasks === null) {
            throw new InvalidSpreadsheetException(__('The file has no Milestones or Tasks sheet. Start from the template.'));
        }

        $projectSheet = $this->sheet($spreadsheet, 'Project');

        return [
            'project' => $projectSheet ? $this->readProject($projectSheet) : null,
            'milestones' => $milestones ? $this->readRows($milestones, array_keys(self::MilestoneColumns), ['due_date']) : [],
            'tasks' => $tasks ? $this->readRows($tasks, array_keys(self::TaskColumns), ['due_date']) : [],
        ];
    }

    private function instructionsSheet(Worksheet $sheet, ?Project $project): void
    {
        $sheet->setTitle(__('Instructions'));
        $lines = [
            [$project ? __('Add tasks to :project', ['project' => $project->name]) : __('Set up a new project'), true],
            [''],
            [__('How to use this template'), true],
            [$project
                ? __('1. On the Milestones sheet, add any new milestones. Existing ones are already listed.')
                : __('1. On the Project sheet, fill in the project name and, optionally, its dates, colour and owner.')],
            [$project ? __('2. On the Tasks sheet, add one task per row.') : __('2. On the Milestones sheet, list the phases of the project, one per row.')],
            [$project ? __('3. Save the file and upload it on the import page.') : __('3. On the Tasks sheet, add one task per row.')],
            [$project ? '' : __('4. Save the file and upload it on the import page.')],
            [''],
            [__('Good to know'), true],
            [__('Only the task title (and the project name) are required. Leave other cells empty to use the defaults.')],
            [__('Pick status, priority, milestone and assignee from the dropdowns. A milestone must be listed on the Milestones sheet.')],
            [__('Assignees are people in your workspace who can work on projects; they are added to the project automatically.')],
            [__('Planned hours are the estimate. Leave Remaining hours empty to start it at the planned hours.')],
            [__('Dates use the format YYYY-MM-DD, for example 2026-12-31.')],
            [__('Nothing is imported if any row has a problem. You will see a list of the rows to fix.')],
        ];

        foreach ($lines as $index => $line) {
            $sheet->setCellValue('A'.($index + 1), $line[0]);
            $sheet->getStyle('A'.($index + 1))->getFont()->setBold($line[1] ?? false)->setSize($index === 0 ? 14 : 11);
        }

        $sheet->getColumnDimension('A')->setWidth(110);
    }

    /**
     * @param  Collection<int, User>  $people
     */
    private function projectSheet(Worksheet $sheet, Collection $people): void
    {
        $sheet->setTitle(__('Project'));
        $sheet->fromArray([__('Field'), __('Value')], null, 'A1');
        $this->styleHeader($sheet, 'A1:B1');

        $row = 2;
        foreach (self::ProjectFields as $key => $label) {
            $sheet->setCellValue("A{$row}", __($label).($key === 'name' ? ' *' : ''));
            $sheet->getStyle("A{$row}")->getFont()->setBold(true);

            match ($key) {
                'start_date', 'due_date' => $this->dateCells($sheet, "B{$row}"),
                'color' => $this->dropdown($sheet, "B{$row}", '"'.implode(',', Team::Colors).'"'),
                'owner' => $this->dropdown($sheet, "B{$row}", $this->listRange(1, max(1, $people->count()))),
                default => null,
            };
            $row++;
        }

        $sheet->setCellValue('B'.(array_search('color', array_keys(self::ProjectFields), true) + 2), 'blue');
        $sheet->getColumnDimension('A')->setWidth(22);
        $sheet->getColumnDimension('B')->setWidth(60);
    }

    /**
     * @return int The number of milestone rows the Tasks sheet dropdown should cover.
     */
    private function milestonesSheet(Worksheet $sheet, ?Project $project): int
    {
        $sheet->setTitle(__('Milestones'));
        $this->header($sheet, self::MilestoneColumns, ['name']);

        $existing = $project?->milestones()->get() ?? collect();
        foreach ($existing->values() as $index => $milestone) {
            $sheet->fromArray([$milestone->name, $milestone->due_date ? ExcelDate::PHPToExcel($milestone->due_date) : null, $milestone->description], null, 'A'.($index + 2));
        }

        $this->dateCells($sheet, 'B2:B201');
        $sheet->getColumnDimension('A')->setWidth(36);
        $sheet->getColumnDimension('B')->setWidth(14);
        $sheet->getColumnDimension('C')->setWidth(60);

        return 200;
    }

    /**
     * Hidden lookup lists for the dropdowns: assignee emails, statuses and priorities.
     *
     * @param  Collection<int, User>  $people
     * @return array{people: int, statuses: int, priorities: int}
     */
    private function listsSheet(Worksheet $sheet, Collection $people): array
    {
        $sheet->setTitle('Lists');
        $sheet->setSheetState(Worksheet::SHEETSTATE_HIDDEN);

        foreach ($people->values() as $index => $person) {
            $sheet->setCellValue('A'.($index + 1), $person->email);
        }
        foreach (TaskStatus::cases() as $index => $status) {
            $sheet->setCellValue('B'.($index + 1), $status->label());
        }
        foreach (TicketPriority::cases() as $index => $priority) {
            $sheet->setCellValue('C'.($index + 1), $priority->label());
        }

        return ['people' => max(1, $people->count()), 'statuses' => count(TaskStatus::cases()), 'priorities' => count(TicketPriority::cases())];
    }

    /**
     * @param  array{people: int, statuses: int, priorities: int}  $lists
     */
    private function tasksSheet(Worksheet $sheet, int $milestoneRows, array $lists): void
    {
        $sheet->setTitle(__('Tasks'));
        $this->header($sheet, self::TaskColumns, ['title']);

        $last = self::TemplateRows + 1;
        $milestonesSheet = str_replace("'", "''", __('Milestones'));

        $this->dropdown($sheet, "B2:B{$last}", "'{$milestonesSheet}'!\$A\$2:\$A\$".($milestoneRows + 1));
        $this->dropdown($sheet, "C2:C{$last}", $this->listRange(2, $lists['statuses']));
        $this->dropdown($sheet, "D2:D{$last}", $this->listRange(3, $lists['priorities']));
        $this->dropdown($sheet, "E2:E{$last}", $this->listRange(1, $lists['people']));
        $this->dateCells($sheet, "I2:I{$last}");

        $points = $sheet->getDataValidation("F2:F{$last}");
        $points->setType(DataValidation::TYPE_WHOLE)->setOperator(DataValidation::OPERATOR_BETWEEN)->setFormula1('0')->setFormula2('100')
            ->setAllowBlank(true)->setShowErrorMessage(true)->setError(__('Story points are a whole number from 0 to 100.'));
        $sheet->setDataValidation("F2:F{$last}", $points);

        $hours = $sheet->getDataValidation("G2:H{$last}");
        $hours->setType(DataValidation::TYPE_DECIMAL)->setOperator(DataValidation::OPERATOR_BETWEEN)->setFormula1('0')->setFormula2('9999')
            ->setAllowBlank(true)->setShowErrorMessage(true)->setError(__('Hours are a number from 0 to 9999, for example 4 or 2.5.'));
        $sheet->setDataValidation("G2:H{$last}", $hours);

        foreach (['A' => 44, 'B' => 26, 'C' => 15, 'D' => 12, 'E' => 30, 'F' => 13, 'G' => 15, 'H' => 17, 'I' => 14, 'J' => 60] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
    }

    /**
     * Write a bold, frozen, filterable header row. Required columns are marked with an asterisk.
     *
     * @param  array<string, string>  $columns
     * @param  list<string>  $required
     */
    private function header(Worksheet $sheet, array $columns, array $required): void
    {
        $labels = array_map(fn (string $key, string $label): string => __($label).(in_array($key, $required, true) ? ' *' : ''), array_keys($columns), $columns);
        $sheet->fromArray($labels, null, 'A1');

        $lastColumn = chr(ord('A') + count($columns) - 1);
        $this->styleHeader($sheet, "A1:{$lastColumn}1");
        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:{$lastColumn}1");
    }

    private function styleHeader(Worksheet $sheet, string $range): void
    {
        $style = $sheet->getStyle($range);
        $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('066FD1');
    }

    private function dropdown(Worksheet $sheet, string $range, string $formula): void
    {
        $validation = $sheet->getDataValidation($range);
        $validation->setType(DataValidation::TYPE_LIST)->setFormula1($formula)
            ->setAllowBlank(true)->setShowDropDown(true)->setShowErrorMessage(true)->setErrorStyle(DataValidation::STYLE_STOP)
            ->setError(__('Pick a value from the list.'));
        $sheet->setDataValidation($range, $validation);
    }

    private function dateCells(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_DATE_YYYYMMDD);
    }

    /**
     * Get an absolute range on the hidden Lists sheet, for column 1 (A) to 3 (C).
     */
    private function listRange(int $column, int $rows): string
    {
        $letter = chr(ord('A') + $column - 1);

        return "Lists!\${$letter}\$1:\${$letter}\${$rows}";
    }

    /**
     * Find a sheet by its English name or its name in any supported language.
     */
    private function sheet(Spreadsheet $spreadsheet, string $englishName): ?Worksheet
    {
        $names = collect(array_keys(config('helpdesk.locales')))
            ->map(fn (string $locale): string => mb_strtolower(__($englishName, locale: $locale)))
            ->push(mb_strtolower($englishName));

        foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
            if ($names->contains(mb_strtolower(trim($sheet->getTitle())))) {
                return $sheet;
            }
        }

        return null;
    }

    /**
     * @return array<string, ?string>
     */
    private function readProject(Worksheet $sheet): array
    {
        $values = [];

        foreach (array_keys(self::ProjectFields) as $index => $key) {
            $cell = $sheet->getCell('B'.($index + 2))->getValue();
            $values[$key] = in_array($key, ['start_date', 'due_date'], true) ? $this->date($cell) : $this->text($cell);
        }

        return $values;
    }

    /**
     * @param  list<string>  $keys
     * @param  list<string>  $dateKeys
     * @return list<array<string, ?string>>
     */
    private function readRows(Worksheet $sheet, array $keys, array $dateKeys): array
    {
        $rows = [];
        $lastColumn = chr(ord('A') + count($keys) - 1);
        $highestRow = min($sheet->getHighestDataRow(), 5000);

        if ($highestRow < 2) {
            return [];
        }

        foreach ($sheet->rangeToArray("A2:{$lastColumn}{$highestRow}", null, false, false) as $offset => $cells) {
            $row = ['row' => (string) ($offset + 2)];

            foreach ($keys as $index => $key) {
                $row[$key] = in_array($key, $dateKeys, true) ? $this->date($cells[$index] ?? null) : $this->text($cells[$index] ?? null);
            }

            if (collect($row)->except('row')->filter(fn (?string $value): bool => $value !== null)->isNotEmpty()) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    private function text(mixed $value): ?string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }

        $text = trim(is_float($value) && floor($value) === $value ? (string) (int) $value : (string) $value);

        return $text === '' ? null : $text;
    }

    /**
     * Read a date cell: an Excel serial number or text such as 2026-12-31 or 31/12/2026.
     * Unreadable text is returned as is, so validation can point at it.
     */
    private function date(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            try {
                return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject($value))->toDateString();
            } catch (Throwable) {
                return (string) $value;
            }
        }

        $text = $this->text($value);

        if ($text === null) {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y', 'Y/m/d'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat("!{$format}", $text);
            } catch (Throwable) {
                continue;
            }

            if ($date instanceof CarbonImmutable && $date->format($format) === $text) {
                return $date->toDateString();
            }
        }

        return $text;
    }
}
