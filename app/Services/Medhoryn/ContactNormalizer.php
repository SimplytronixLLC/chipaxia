<?php

namespace App\Services\Medhoryn;

final class ContactNormalizer
{
    /** @return array{email: string, domain: string}|null */
    public function normalize(string $value): ?array
    {
        $email = strtolower(trim($value));
        if (strlen($email) > 254 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $separator = strrpos($email, '@');
        if ($separator === false) {
            return null;
        }

        return ['email' => $email, 'domain' => substr($email, $separator + 1)];
    }

    /**
     * @param  array<int, mixed>  $headers
     * @return array<string, int>
     */
    public function mapHeaders(array $headers): array
    {
        $aliases = [
            'email' => ['email', 'emailaddress', 'emailid', 'workemail', 'businessemail', 'contactemail', 'email1'],
            'name' => ['name', 'fullname', 'contactname', 'contactperson'],
            'company' => ['company', 'companyname', 'organization', 'organisation', 'businessname'],
        ];
        $mapping = [];
        foreach ($headers as $index => $header) {
            $key = preg_replace('/[^a-z0-9]/', '', strtolower(trim((string) $header)));
            foreach ($aliases as $field => $names) {
                if (in_array($key, $names, true) && ! array_key_exists($field, $mapping)) {
                    $mapping[$field] = $index;
                }
            }
        }

        return $mapping;
    }
}
