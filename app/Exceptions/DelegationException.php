<?php

namespace App\Exceptions;

use DomainException;

/** Vi phạm quy tắc ủy quyền duyệt; thông điệp tiếng Việt, hiển thị thẳng cho người dùng. */
class DelegationException extends DomainException {}
