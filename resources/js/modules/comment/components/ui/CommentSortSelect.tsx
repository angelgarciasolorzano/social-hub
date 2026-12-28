import type { JSX } from "react";
import { useState } from "react";

import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/shared/components/shadcn/ui/select";

import { useTranslation } from "@/shared/hooks";

import type { CommentSort } from "../../types/comment";

interface CommentSortSelectProps {
  commentSort: CommentSort;
  isSorting: boolean;
  onSortChange: (sort: CommentSort) => void;
}

function CommentSortSelect(props: CommentSortSelectProps): JSX.Element {
  const { commentSort, isSorting, onSortChange } = props;

  const { t } = useTranslation();

  const [isOpen, setIsOpen] = useState<boolean>(false);

  return (
    <Select
      onOpenChange={(open) => {
        setIsOpen(open && !isSorting);
      }}
      onValueChange={(sort) => {
        onSortChange(sort as CommentSort);
      }}
      open={isOpen}
      value={commentSort}
    >
      <SelectTrigger
        aria-disabled={isSorting}
        aria-label={t("comment/thread.sort.label")}
        className="cursor-pointer aria-disabled:cursor-not-allowed aria-disabled:opacity-50"
        size="sm"
      >
        <SelectValue />
      </SelectTrigger>

      <SelectContent align="end">
        <SelectItem value="newest">{t("comment/thread.sort.newest")}</SelectItem>
        <SelectItem value="oldest">{t("comment/thread.sort.oldest")}</SelectItem>
      </SelectContent>
    </Select>
  );
}

export default CommentSortSelect;
