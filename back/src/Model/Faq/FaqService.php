<?php
declare(strict_types=1);

namespace App\Model\Faq;

use App\Core\Log\Log;
use App\Model\Common\PageDto;
use App\Model\User\UserService;

final class FaqService
{
    public function __construct(
        private readonly FaqDao $faq,
        private readonly UserService $users,
    ) {
    }

    /** @return PageDto<FaqDto> */
    public function findMany(FaqSearchParams $params): PageDto
    {
        [$rows, $total] = $this->faq->findManyVisible($params);

        return PageDto::of(FaqMapper::toDtos($rows), $params->page, $total);
    }

    /** @return list<FaqDto> */
    public function findAll(string $userId): array
    {
        $this->assertCanManageFaq($userId);

        return FaqMapper::toDtos($this->faq->findAllOrdered());
    }

    public function findOne(string $id): FaqDto
    {
        return FaqMapper::toDto($this->faq->findVisibleById($id) ?? throw FaqException::notFound($id));
    }

    public function create(FaqCreateDto $dto, string $userId): FaqDto
    {
        $this->assertCanManageFaq($userId);
        $id = $this->faq->create(FaqMapper::toRow($dto));
        Log::audit('faq.create', 'faq', $id, 'success', ['user_id' => $userId]);

        return $this->findForWrite($id);
    }

    public function update(string $id, FaqUpdateDto $dto, string $userId): FaqDto
    {
        $this->assertCanManageFaq($userId);
        $this->findForWrite($id);
        $this->faq->updateById($id, FaqMapper::toUpdateRow($dto));
        Log::audit('faq.update', 'faq', $id, 'success', ['user_id' => $userId, 'fields' => $dto->provided]);

        return $this->findForWrite($id);
    }

    public function delete(string $id, string $userId): void
    {
        $this->assertCanManageFaq($userId);
        if ($this->faq->deleteById($id) === 0) {
            throw FaqException::notFound($id);
        }
        Log::audit('faq.delete', 'faq', $id, 'success', ['user_id' => $userId]);
    }

    private function assertCanManageFaq(string $userId): void
    {
        if (!$this->users->isAdmin($userId)) {
            throw FaqException::adminRequired();
        }
    }

    private function findForWrite(string $id): FaqDto
    {
        return FaqMapper::toDto($this->faq->findForWriteById($id) ?? throw FaqException::notFound($id));
    }
}
