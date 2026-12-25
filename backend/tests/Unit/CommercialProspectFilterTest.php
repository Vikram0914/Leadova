<?php

namespace Tests\Unit;

use App\Services\Discovery\CommercialProspectFilter;
use PHPUnit\Framework\TestCase;

class CommercialProspectFilterTest extends TestCase
{
    public function test_clear_public_institutions_are_excluded(): void
    {
        $filter = new CommercialProspectFilter();
        foreach (['IIT Madras', 'Indian Institute of Technology Madras', 'Madras Institute of Technology', 'Anna University', 'University of Madras', 'GH Chennai', 'Government General Hospital', 'Govt. Hospital', 'Rajiv Gandhi Government General Hospital', 'Chennai Municipal Corporation'] as $name) {
            $this->assertNotNull($filter->rejectionReason(['name' => $name]), $name);
        }
        $this->assertSame('public_operator', $filter->rejectionReason(['name' => 'Community Clinic', 'datasource' => ['raw' => ['operator:type' => 'public']]]));
    }

    public function test_private_education_and_healthcare_remain_eligible(): void
    {
        $filter = new CommercialProspectFilter();
        foreach (['Chennai Public School', 'Apollo Hospital', 'Private Dental Clinic', 'Government Approved Private Clinic', 'Bayleaf Bakehouse'] as $name) {
            $this->assertNull($filter->rejectionReason(['name' => $name, 'categories' => ['healthcare.clinic']]), $name);
        }
    }
}
