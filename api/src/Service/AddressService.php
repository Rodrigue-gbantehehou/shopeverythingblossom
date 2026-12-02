<?php

namespace App\Service;

use App\Dto\AddressInput;
use App\Entity\Address;
use App\Entity\User;
use App\Repository\AddressRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class AddressService
{
    public function __construct(
        private readonly AddressRepository $addresses,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** @return array{items: list<array<string, mixed>>, total: int} */
    public function list(User $user, int $page, int $pageSize): array
    {
        return [
            'items' => array_map($this->serializeForApi(...), $this->addresses->findForUser($user, $page, $pageSize)),
            'total' => $this->addresses->countForUser($user),
        ];
    }

    /** @return array<string, mixed>|null */
    public function get(User $user, string $id): ?array
    {
        $address = $this->addresses->findOwnedById($user, $id);
        return $address === null ? null : $this->serializeForApi($address);
    }

    public function create(User $user, AddressInput $input): Address
    {
        return $this->entityManager->wrapInTransaction(function () use ($user, $input): Address {
            $this->entityManager->lock($user, LockMode::PESSIMISTIC_WRITE);
            $address = new Address($user, $input->label, $input->recipientName, $input->phone, $input->countryCode, $input->city, $input->addressLine1);
            $this->applyInput($address, $input);
            $this->clearConflictingDefaults($user, $address);
            $this->entityManager->persist($address);
            return $address;
        });
    }

    public function update(User $user, string $id, AddressInput $input): ?Address
    {
        $address = $this->addresses->findOwnedById($user, $id);
        if ($address === null) {
            return null;
        }

        return $this->entityManager->wrapInTransaction(function () use ($user, $address, $input): Address {
            $this->entityManager->lock($user, LockMode::PESSIMISTIC_WRITE);
            $this->applyInput($address, $input);
            $this->clearConflictingDefaults($user, $address);
            return $address;
        });
    }

    public function delete(User $user, string $id): bool
    {
        $address = $this->addresses->findOwnedById($user, $id);
        if ($address === null) {
            return false;
        }

        $this->entityManager->wrapInTransaction(function () use ($user, $address): void {
            $this->entityManager->lock($user, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->remove($address);
        });
        return true;
    }

    /** @return array<string, mixed> */
    public function serializeForApi(Address $address): array
    {
        return [
            'id' => $address->getId(),
            'label' => $address->getLabel(),
            'recipientName' => $address->getRecipientName(),
            'phone' => $address->getPhone(),
            'countryCode' => $address->getCountryCode(),
            'city' => $address->getCity(),
            'region' => $address->getRegion(),
            'addressLine1' => $address->getAddressLine1(),
            'addressLine2' => $address->getAddressLine2(),
            'postalCode' => $address->getPostalCode(),
            'defaultShipping' => $address->isDefaultShipping(),
            'defaultBilling' => $address->isDefaultBilling(),
        ];
    }

    private function applyInput(Address $address, AddressInput $input): void
    {
        $address->updateDetails(
            $input->label,
            $input->recipientName,
            $input->phone,
            $input->countryCode,
            $input->city,
            $input->addressLine1,
            $input->region,
            $input->addressLine2,
            $input->postalCode,
        );
        $address->setDefaultShipping($input->defaultShipping);
        $address->setDefaultBilling($input->defaultBilling);
    }

    private function clearConflictingDefaults(User $user, Address $address): void
    {
        $this->addresses->clearOtherDefaults($user, $address->getId(), $address->isDefaultShipping(), $address->isDefaultBilling());
    }
}
