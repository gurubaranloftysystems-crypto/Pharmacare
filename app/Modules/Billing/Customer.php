<?php
/**
 * app/Modules/Billing/Customer.php
 * 
 * PharmaCare Billing Module - Customer Model
 * Entity structure, validation, and data transformation
 * 
 * Pattern: Custom MVC Model
 * Responsibilities: Entity structure, validation, DTO definitions
 * Restrictions: No SQL, No business logic, No HTML, No API calls
 */

namespace PharmaCare\Modules\Billing;

use PharmaCare\Core\Model;

class Customer extends Model
{
    /**
     * Customer properties with type hints
     */
    private int $nCustomerId = 0;
    private string $sName = '';
    private string $sPhone = '';
    private string $sEmail = '';
    private string $sAddress = '';
    private string $sCity = '';
    private string $sState = '';
    private string $sPincode = '';
    private string $sGSTIN = '';
    private bool $bIsActive = true;

    /**
     * Validation errors collection
     */
    private array $aErrors = [];

    /**
     * Constructor - initialize from array if provided
     */
    public function __construct(array $data = [])
    {
        if (!empty($data)) {
            $this->fromArray($data);
        }
    }

    /**
     * Get Customer ID
     */
    public function getCustomerId(): int
    {
        return $this->nCustomerId;
    }

    /**
     * Set Customer ID
     */
    public function setCustomerId(int $nCustomerId): self
    {
        $this->nCustomerId = $nCustomerId;
        return $this;
    }

    /**
     * Get Customer Name
     */
    public function getName(): string
    {
        return $this->sName;
    }

    /**
     * Set Customer Name
     */
    public function setName(string $sName): self
    {
        $this->sName = trim($sName);
        return $this;
    }

    /**
     * Get Phone Number
     */
    public function getPhone(): string
    {
        return $this->sPhone;
    }

    /**
     * Set Phone Number
     */
    public function setPhone(string $sPhone): self
    {
        $this->sPhone = trim($sPhone);
        return $this;
    }

    /**
     * Get Email Address
     */
    public function getEmail(): string
    {
        return $this->sEmail;
    }

    /**
     * Set Email Address
     */
    public function setEmail(string $sEmail): self
    {
        $this->sEmail = trim($sEmail);
        return $this;
    }

    /**
     * Get Address
     */
    public function getAddress(): string
    {
        return $this->sAddress;
    }

    /**
     * Set Address
     */
    public function setAddress(string $sAddress): self
    {
        $this->sAddress = trim($sAddress);
        return $this;
    }

    /**
     * Get City
     */
    public function getCity(): string
    {
        return $this->sCity;
    }

    /**
     * Set City
     */
    public function setCity(string $sCity): self
    {
        $this->sCity = trim($sCity);
        return $this;
    }

    /**
     * Get State
     */
    public function getState(): string
    {
        return $this->sState;
    }

    /**
     * Set State
     */
    public function setState(string $sState): self
    {
        $this->sState = trim($sState);
        return $this;
    }

    /**
     * Get Pincode
     */
    public function getPincode(): string
    {
        return $this->sPincode;
    }

    /**
     * Set Pincode
     */
    public function setPincode(string $sPincode): self
    {
        $this->sPincode = trim($sPincode);
        return $this;
    }

    /**
     * Get GSTIN
     */
    public function getGSTIN(): string
    {
        return $this->sGSTIN;
    }

    /**
     * Set GSTIN
     */
    public function setGSTIN(string $sGSTIN): self
    {
        $this->sGSTIN = trim($sGSTIN);
        return $this;
    }

    /**
     * Get Active Status
     */
    public function isActive(): bool
    {
        return $this->bIsActive;
    }

    /**
     * Set Active Status
     */
    public function setActive(bool $bIsActive): self
    {
        $this->bIsActive = $bIsActive;
        return $this;
    }

    /**
     * Get validation errors
     */
    public function getErrors(): array
    {
        return $this->aErrors;
    }

    /**
     * Has validation errors
     */
    public function hasErrors(): bool
    {
        return !empty($this->aErrors);
    }

    /**
     * Clear validation errors
     */
    public function clearErrors(): self
    {
        $this->aErrors = [];
        return $this;
    }

    /**
     * Add validation error
     */
    private function addError(string $field, string $message): void
    {
        $this->aErrors[$field] = $message;
    }

    /**
     * Populate entity from array
     */
    public function fromArray(array $data): self
    {
        if (isset($data['nCustomerId'])) {
            $this->nCustomerId = (int)$data['nCustomerId'];
        }
        if (isset($data['sName'])) {
            $this->sName = trim($data['sName']);
        }
        if (isset($data['sPhone'])) {
            $this->sPhone = trim($data['sPhone']);
        }
        if (isset($data['sEmail'])) {
            $this->sEmail = trim($data['sEmail']);
        }
        if (isset($data['sAddress'])) {
            $this->sAddress = trim($data['sAddress']);
        }
        if (isset($data['sCity'])) {
            $this->sCity = trim($data['sCity']);
        }
        if (isset($data['sState'])) {
            $this->sState = trim($data['sState']);
        }
        if (isset($data['sPincode'])) {
            $this->sPincode = trim($data['sPincode']);
        }
        if (isset($data['sGSTIN'])) {
            $this->sGSTIN = trim($data['sGSTIN']);
        }
        if (isset($data['bIsActive'])) {
            $this->bIsActive = (bool)$data['bIsActive'];
        }
        return $this;
    }

    /**
     * Convert entity to array
     */
    public function toArray(): array
    {
        return [
            'nCustomerId' => $this->nCustomerId,
            'sName' => $this->sName,
            'sPhone' => $this->sPhone,
            'sEmail' => $this->sEmail,
            'sAddress' => $this->sAddress,
            'sCity' => $this->sCity,
            'sState' => $this->sState,
            'sPincode' => $this->sPincode,
            'sGSTIN' => $this->sGSTIN,
            'bIsActive' => $this->bIsActive,
        ];
    }

    /**
     * Validate customer entity
     * 
     * Rules:
     * - sName: required, non-empty string
     * - sPhone: required, unique, valid phone format (10-15 digits, optional +country code)
     * - sEmail: required if provided, valid email format
     * - sPincode: 6 digits if provided
     * - sGSTIN: 15 character alphanumeric if provided
     * 
     * @return bool True if valid, false otherwise
     */
    public function validate(): bool
    {
        // Clear previous errors
        $this->clearErrors();

        // Validate Name - Required
        if (empty($this->sName)) {
            $this->addError('sName', 'Customer name is required');
        } elseif (strlen($this->sName) < 2) {
            $this->addError('sName', 'Customer name must be at least 2 characters');
        } elseif (strlen($this->sName) > 100) {
            $this->addError('sName', 'Customer name cannot exceed 100 characters');
        }

        // Validate Phone - Required and Unique
        if (empty($this->sPhone)) {
            $this->addError('sPhone', 'Phone number is required');
        } elseif (!$this->isValidPhone($this->sPhone)) {
            $this->addError('sPhone', 'Phone number format is invalid (10-15 digits, optional +country code)');
        }

        // Validate Email - Valid format if provided
        if (!empty($this->sEmail)) {
            if (!$this->isValidEmail($this->sEmail)) {
                $this->addError('sEmail', 'Email address format is invalid');
            }
        }

        // Validate Pincode - 6 digits if provided
        if (!empty($this->sPincode)) {
            if (!$this->isValidPincode($this->sPincode)) {
                $this->addError('sPincode', 'Pincode must be 6 digits');
            }
        }

        // Validate GSTIN - 15 character format if provided
        if (!empty($this->sGSTIN)) {
            if (!$this->isValidGSTIN($this->sGSTIN)) {
                $this->addError('sGSTIN', 'GSTIN must be 15 alphanumeric characters');
            }
        }

        // Validate Address length if provided
        if (!empty($this->sAddress) && strlen($this->sAddress) > 255) {
            $this->addError('sAddress', 'Address cannot exceed 255 characters');
        }

        // Validate City length if provided
        if (!empty($this->sCity) && strlen($this->sCity) > 50) {
            $this->addError('sCity', 'City cannot exceed 50 characters');
        }

        // Validate State length if provided
        if (!empty($this->sState) && strlen($this->sState) > 50) {
            $this->addError('sState', 'State cannot exceed 50 characters');
        }

        return !$this->hasErrors();
    }

    /**
     * Validate phone number format
     * Accepts: +country-code followed by 10-15 digits, or just 10-15 digits
     * 
     * @param string $phone
     * @return bool
     */
    private function isValidPhone(string $phone): bool
    {
        // Remove spaces, hyphens, parentheses
        $cleaned = preg_replace('/[\s\-\(\)]/', '', $phone);
        
        // Pattern: optional + and country code, then 10-15 digits total
        // Examples: +919876543210, 9876543210, +1-987-654-3210
        $pattern = '/^(\+\d{1,3})?[\d]{10,15}$/';
        
        return preg_match($pattern, $cleaned) === 1;
    }

    /**
     * Validate email format
     * 
     * @param string $email
     * @return bool
     */
    private function isValidEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Validate pincode format (6 digits)
     * 
     * @param string $pincode
     * @return bool
     */
    private function isValidPincode(string $pincode): bool
    {
        return preg_match('/^\d{6}$/', trim($pincode)) === 1;
    }

    /**
     * Validate GSTIN format (15 character alphanumeric)
     * Indian GSTIN format: 2-digit state code + 10-digit PAN + 1-digit entity + 1-digit check
     * 
     * @param string $gstin
     * @return bool
     */
    private function isValidGSTIN(string $gstin): bool
    {
        return preg_match('/^[0-9A-Za-z]{15}$/', trim($gstin)) === 1;
    }

    /**
     * Check if customer is new (no ID assigned)
     */
    public function isNew(): bool
    {
        return $this->nCustomerId === 0;
    }

    /**
     * Export as JSON (for API responses)
     */
    public function toJSON(): string
    {
        return json_encode($this->toArray());
    }
}
