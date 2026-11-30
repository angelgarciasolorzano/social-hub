import type { JSX } from "react";

import { X } from "lucide-react";

import {
  AnnouncementBadge,
  AnnouncementBody,
  AnnouncementButton,
  announcementTypeStyles,
} from "@/modules/announcement/components/AnnouncementContent";
import type { Translate } from "@/modules/announcement/hooks/useAnnouncementDismiss";
import type { Announcement } from "@/modules/announcement/types/announcement";

import { Button } from "@/shared/components/shadcn/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/shadcn/ui/dialog";

import { cn } from "@/shared/lib/utils";

interface AnnouncementDialogProps {
  announcement: Announcement;
  onClose: (announcement: Announcement) => void;
  t: Translate;
}

function AnnouncementDialog(props: AnnouncementDialogProps): JSX.Element {
  const { announcement, onClose, t } = props;

  const { Icon } = announcementTypeStyles[announcement.type];

  const hasButton = announcement.buttonLabel !== null && announcement.buttonUrl !== null;

  const close = (): void => {
    onClose(announcement);
  };

  return (
    <Dialog
      onOpenChange={(isOpen) => {
        if (!isOpen) {
          close();
        }
      }}
      open
    >
      <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-md" showCloseButton={false}>
        {announcement.imageUrl !== null && (
          <img
            alt=""
            className="aspect-16/7 w-full border-b object-cover"
            src={announcement.imageUrl}
          />
        )}

        <Button
          aria-label={t("announcement/system.close_named", { title: announcement.title })}
          className={cn(
            "absolute top-3 right-3 rounded-full text-muted-foreground",
            announcement.imageUrl !== null && "bg-background/90 hover:bg-background",
          )}
          onClick={close}
          size="icon-sm"
          type="button"
          variant="ghost"
        >
          <X />
        </Button>

        <DialogHeader className="gap-3 p-6 pb-2 text-left">
          <AnnouncementBadge
            announcement={announcement}
            label={t(`announcement/system.types.${announcement.type}`)}
          />

          <DialogTitle
            className="flex items-start gap-2 pr-8 text-xl leading-snug"
            lang={announcement.locale}
          >
            <Icon aria-hidden="true" className="mt-1 size-5 shrink-0 text-muted-foreground" />
            {announcement.title}
          </DialogTitle>
        </DialogHeader>

        <DialogDescription asChild>
          <div className="px-6 pb-6">
            <AnnouncementBody announcement={announcement} />
          </div>
        </DialogDescription>

        <DialogFooter className="border-t bg-muted/50 px-6 py-4">
          {hasButton ? (
            <>
              <Button onClick={close} size="sm" type="button" variant="outline">
                {t("announcement/system.not_now")}
              </Button>

              <AnnouncementButton announcement={announcement} onAction={close} variant="default" />
            </>
          ) : (
            <Button onClick={close} size="sm" type="button">
              {t("announcement/system.understood")}
            </Button>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

export default AnnouncementDialog;
