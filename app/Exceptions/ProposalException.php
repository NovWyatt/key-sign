<?php

namespace App\Exceptions;

use DomainException;

/** Vi phạm quy tắc nghiệp vụ của phiếu; thông điệp tiếng Việt, hiển thị thẳng cho người dùng. */
class ProposalException extends DomainException {}
