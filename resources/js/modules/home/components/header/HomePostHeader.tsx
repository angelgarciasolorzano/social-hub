import type { Dispatch, JSX, SetStateAction } from "react";

import { HiOutlinePlus } from "react-icons/hi2";

import PostDialog from "@/modules/post/components/PostDialog";

import { Tooltip, TooltipContent, TooltipTrigger } from "@/shared/components/shadcn/ui/tooltip";

import { useTranslation } from "@/shared/hooks";

interface HomePostHeaderProps {
  isOpenModal: boolean;
  setIsOpenModal: Dispatch<SetStateAction<boolean>>;
}

function HomePostHeader({ isOpenModal, setIsOpenModal }: HomePostHeaderProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <>
      <Tooltip>
        <TooltipTrigger asChild>
          <button
            aria-label={t("post/form.dialog.open")}
            className="cursor-pointer rounded-md border border-gray-200 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:border-gray-700"
            onClick={() => {
              setIsOpenModal(true);
            }}
            type="button"
          >
            <HiOutlinePlus
              aria-hidden="true"
              className="h-8 w-8 text-gray-600 dark:text-gray-200"
            />
          </button>
        </TooltipTrigger>

        <TooltipContent>{t("post/form.dialog.open")}</TooltipContent>
      </Tooltip>

      <PostDialog open={isOpenModal} setOpen={setIsOpenModal} />
    </>
  );
}

export default HomePostHeader;
