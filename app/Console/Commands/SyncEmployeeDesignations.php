<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Modules\Employee\Models\Department;
use Modules\Employee\Models\Designation;
use Modules\Employee\Models\Employee;

class SyncEmployeeDesignations extends Command
{
    protected $signature = 'employees:sync-from-sheet';
    protected $description = 'Sync employee departments and designations from the Employee Details sheet';

    public function handle(): int
    {
        $rows = [
            ['4', 'Anoj Wijayaratne', 'anoj@loopsintegrated.com', 'Operations', 'Executive Director'],
            ['7', 'Oken Silva', 'oken@loopsintegrated.com', 'Digital Mkt', 'Head of Digital Marketing'],
            ['9', 'Shehan Selvanayagam', 'shehan@loopsintegrated.com', 'Operations', 'Managing Director'],
            ['26', 'Mohomed Rifky', 'rifky@loopsintegrated.com', 'Finance', 'Senior Manager - Finance'],
            ['31', 'Malith Rajitha Perera', 'malith@loopsintegrated.com', 'Digital Mkt', 'Art Director/Lead Animator'],
            ['87', 'Sithivinayagam Logini', 'logini@loopsintegrated.com', 'Finance', 'Assitant Manager - Finance'],
            ['111', 'Arosh Somatilake', 'arosh@loopsintegrated.com', 'IT', 'Head of IT'],
            ['121', 'Perez Daniel', 'perez@loopsintegrated.com', 'Creative', 'Executive Creative Director'],
            ['132', 'Sahan Prageeth', 'sahan@loopsintegrated.com', 'Digital Mkt', 'Senior Graphic Designer'],
            ['142', 'Bravin Sivaasuthen', 'bravin@loopsintegrated.com', 'Digital Mkt', 'Senior Graphic Designer'],
            ['158', 'Suranga Pushpa Kumara', null, 'HR & Admin', 'Administrative Assistant'],
            ['173', 'Varuni Jayasekera', 'varuni@loopsintegrated.com', 'Brand Mgt', 'Head of Brand Management'],
            ['174', 'Nathasha Wickramasinghe', 'nathasha@loopsintegrated.com', 'Digital Mkt', 'Content Marketing Lead'],
            ['177', 'Livinya Ranwalage', 'livinya@loopsintegrated.com', 'Digital Mkt', 'Creative Copywriter - Digital'],
            ['189', 'Sanjaya Withanaarachchi', 'sanjaya@loopsintegrated.com', 'Brand Mgt', 'Assistant Brand Manager'],
            ['190', 'Supuni Rathnayake', 'supuni@loopsintegrated.com', 'HR & Admin', 'Senior Executive - HR & Operations'],
            ['191', 'Pamesha Peiris', 'pamesha@loopsintegrated.com', 'Business Dev.', 'Senior Executive - Business Development'],
            ['192', 'Isuru Meegahawattha', 'isuru@loopsintegrated.com', 'Creative', 'Art Director'],
            ['193', 'Madara Gunathilaka', 'madara@loopsintegrated.com', 'IT', 'Junior Web Developer'],
            ['198', 'Irangi Wadumesthri', 'irangi@loopsintegrated.com', 'Digital Mkt', 'Senior Manager - Digital Marketing'],
            ['201', 'Thisaru Fernando', 'thisaru@loopsintegrated.com', 'Creative', 'Senior Creative Copywriter'],
            ['204', 'Keshaka Kularatne', 'keshaka@loopsintegrated.com', 'Digital Mkt', 'AI Content Creation & Design Specialist'],
            ['205', 'Sahan Hasaranga', 'sahanh@loopsintegrated.com', 'IT', 'IT Administrator'],
            ['206', 'Yoshini Hewawasam', 'yoshini@loopsintegrated.com', 'Brand Mgt', 'Assistant Brand Manager'],
            ['207', 'Kavindi Witharana', 'kavindi@loopsintegrated.com', 'Digital Mkt', 'Copywriter - Digital'],
            ['210', 'I. Saseendran', 'saseendran@loopsintegrated.com', 'Creative', 'Senior Art Director'],
            ['213', 'Micaiah Andrew', 'micaiah@loopsintegrated.com', 'Brand Mgt', 'Senior Brand Executive'],
            ['215', 'Selvaratnam Kohilan', 'kohilan@loopsintegrated.com', 'IT', 'Business Development Executive - IT'],
            ['216', 'Shehan Rathnayaka', 'smaneesha@loopsintegrated.com', 'Digital Mkt', 'Junior Creative Designer'],
            ['217', 'Zaharan Ameer', 'ameer@loopsintegrated.com', 'Business Dev.', 'Business Development Executive'],
            ['219', 'Shehan Liyanage', 'gayuru@loopsintegrated.com', 'Brand Mgt', 'Account Group Head'],
            ['221', 'Sithum Perera', 'sithum@loopsintegrated.com', 'Digital Mkt', 'Junior Creative Designer'],
            ['222', 'Gayumi Wijewardana', 'gayumi@loopsintegrated.com', 'Digital Mkt', 'English Copywriter - Digital'],
            ['224', 'Shimal Fernando', 'shimal@loopsintegrated.com', 'IT', 'AI Developer'],
            ['225', 'Janidu Siriwardena', 'janidu@loopsintegrated.com', 'Digital Mkt', 'Associate Director - Strategy'],
            ['227', 'Thabeth Carim', 'thabeth@loopsintegrated.com', 'Digital Mkt', 'English Copywriter - Digital'],
            ['228', 'Kavindu Dasanayake', 'kavindu@loopsintegrated.com', 'Digital Mkt', 'AI Content Creator'],
            ['230', 'Gimhani Sadanka', 'gimhani@loopsintegrated.com', 'Finance', 'Junior Finance Executive'],
            ['231', 'Ashen Peiris', 'ashen@loopsintegrated.com', 'Brand Mgt', 'Assistant Brand Manager'],
            ['232', 'Nishella Dissanayake', 'nishella@loopsintegrated.com', 'Brand Mgt', 'Junior Brand Coordinator'],
            ['233', 'Isindu Udugampola', 'isindu@loopsintegrated.com', 'Digital Mkt', 'Junior Copywriter - Digital'],
            ['234', 'Uzair Sirajudeen', 'uzair@loopsintegrated.com', 'Digital Mkt', 'Graphic Designer'],
            ['Contract', 'Heshan Karunarathne', 'heshan@loopsintegrated.com', 'Business Dev.', 'Senior Manager - Business Development'],
            ['Contract', 'Dilmith Ranasinghe', 'dilmith@loopsintegrated.com', 'IT', 'AI Developer'],
            ['Intern', 'Elisha Hewaratne', 'Elisha@loopsintegrated.com', 'Digital Mkt', 'Digital Marketing Intern'],
        ];

        $updated = 0;
        $notFound = [];

        foreach ($rows as [$empNo, $name, $email, $deptName, $desigName]) {
            $emp = null;
            if ($email) {
                $emp = Employee::where('company_email', $email)
                    ->orWhereHas('user', fn ($q) => $q->where('email', $email))
                    ->first();
            }
            if (!$emp && is_numeric($empNo)) {
                $emp = Employee::where('employee_id_number', 'BIO-' . $empNo)
                    ->orWhere('employee_id_number', $empNo)
                    ->first();
            }
            if (!$emp) {
                $firstName = explode(' ', $name)[0];
                $emp = Employee::whereHas('user', fn ($q) => $q->where('name', 'like', '%' . $name . '%')->orWhere('name', 'like', $firstName . '%'))->first();
            }
            if (!$emp) {
                $notFound[] = "{$name} (" . ($email ?: $empNo) . ")";
                continue;
            }

            $dept = Department::firstOrCreate(['name' => trim($deptName)]);
            $desig = Designation::firstOrCreate(['name' => trim($desigName)]);

            $emp->update([
                'department_id' => $dept->id,
                'designation_id' => $desig->id,
            ]);
            $updated++;
        }

        $this->info("Updated: {$updated} / " . count($rows));
        if (!empty($notFound)) {
            $this->warn('Not found: ' . implode(', ', $notFound));
        }

        return self::SUCCESS;
    }
}
