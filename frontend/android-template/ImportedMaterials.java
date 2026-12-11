package id.al.musaadah.akidah;

import android.content.ContentResolver;
import android.database.Cursor;
import android.graphics.pdf.PdfRenderer;
import android.net.Uri;
import android.os.ParcelFileDescriptor;
import android.provider.OpenableColumns;

import com.getcapacitor.JSArray;
import com.getcapacitor.JSObject;

import java.io.File;
import java.io.FileOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.util.Arrays;
import java.util.Comparator;
import java.util.Locale;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

final class ImportedMaterials {
    static final String[] MIME_TYPES = {
        "application/pdf", "image/jpeg", "image/png", "image/webp", "video/mp4", "audio/mpeg"
    };
    private static final long MAX_BYTES = 150L * 1024 * 1024;
    private static final Pattern HASH = Pattern.compile("[a-f0-9]{64}");
    private static final Pattern STORED_NAME = Pattern.compile("([a-f0-9]{64})_(.+)\\.(pdf|jpg|png|webp|mp4|mp3)");
    private final File folder;

    ImportedMaterials(File filesDir, int grade) {
        if (grade < 10 || grade > 12) throw new IllegalArgumentException("Kelas materi tidak valid.");
        folder = new File(new File(filesDir, "imported-materials"), Integer.toString(grade));
    }

    JSArray list() {
        JSArray items = new JSArray();
        File[] files = folder.listFiles(file -> file.isFile() && STORED_NAME.matcher(file.getName()).matches());
        if (files == null) return items;
        Arrays.sort(files, Comparator.comparing(file -> file.getName().substring(65), String.CASE_INSENSITIVE_ORDER));
        for (File file : files) {
            Matcher name = STORED_NAME.matcher(file.getName());
            if (!name.matches()) continue;
            String ext = name.group(3);
            String kind = ext.equals("mp4") ? "video" : ext.equals("mp3") ? "audio" : ext.equals("pdf") ? "pdf" : "image";
            items.put(new JSObject().put("id", name.group(1)).put("name", name.group(2) + "." + ext)
                .put("kind", kind).put("path", Uri.fromFile(file).toString()));
        }
        return items;
    }

    private File find(String hash) {
        if (!HASH.matcher(hash).matches()) throw new IllegalArgumentException("Identitas materi tidak valid.");
        File[] files = folder.listFiles(file -> file.isFile() && file.getName().startsWith(hash + "_")
            && STORED_NAME.matcher(file.getName()).matches());
        return files == null || files.length == 0 ? null : files[0];
    }

    File pdf(String hash) {
        File file = find(hash);
        if (file == null || !file.getName().endsWith(".pdf")) throw new IllegalArgumentException("PDF tidak ditemukan di HP.");
        return file;
    }

    boolean copy(ContentResolver resolver, Uri uri) throws Exception {
        if (!folder.isDirectory() && !folder.mkdirs()) throw new IOException("Folder materi tidak dapat dibuat.");
        File partial = File.createTempFile("import-", ".partial", folder);
        try {
            MessageDigest digest = MessageDigest.getInstance("SHA-256");
            String extension;
            try (InputStream input = resolver.openInputStream(uri); FileOutputStream output = new FileOutputStream(partial)) {
                if (input == null) throw new IOException("File tidak dapat dibaca. Simpan file ke Unduhan terlebih dahulu.");
                byte[] header = new byte[16];
                int length = 0;
                while (length < header.length) {
                    int n = input.read(header, length, header.length - length);
                    if (n < 0) break;
                    length += n;
                }
                extension = extension(header, length);
                output.write(header, 0, length);
                digest.update(header, 0, length);
                byte[] buffer = new byte[65536];
                long size = length;
                int n;
                while ((n = input.read(buffer)) != -1) {
                    size += n;
                    if (size > MAX_BYTES) throw new IOException("Ukuran file melebihi 150 MiB.");
                    output.write(buffer, 0, n);
                    digest.update(buffer, 0, n);
                }
                output.getFD().sync();
            }
            StringBuilder hash = new StringBuilder();
            for (byte b : digest.digest()) hash.append(String.format(Locale.ROOT, "%02x", b & 0xff));
            if (find(hash.toString()) != null) return false;
            if (extension.equals("pdf")) verifyPdf(partial);
            File target = new File(folder, hash + "_" + title(resolver, uri) + "." + extension);
            if (!partial.renameTo(target)) throw new IOException("File tidak dapat disimpan di HP.");
            return true;
        } finally {
            if (partial.isFile()) partial.delete();
        }
    }

    private static String extension(byte[] header, int length) throws IOException {
        String prefix = new String(header, 0, length, StandardCharsets.ISO_8859_1);
        if (prefix.startsWith("%PDF-")) return "pdf";
        if (prefix.startsWith("\u0089PNG\r\n\u001a\n")) return "png";
        if (length >= 3 && (header[0] & 255) == 255 && (header[1] & 255) == 216 && (header[2] & 255) == 255) return "jpg";
        if (length >= 12 && prefix.startsWith("RIFF") && prefix.startsWith("WEBP", 8)) return "webp";
        if (length >= 12 && prefix.startsWith("ftyp", 4)) return "mp4";
        if (prefix.startsWith("ID3") || (length >= 4 && (header[0] & 255) == 255 && (header[1] & 224) == 224
            && (header[1] & 6) != 0)) return "mp3";
        throw new IOException("Format tidak didukung. Pilih PDF, JPG, PNG, WebP, MP4, atau MP3.");
    }

    private static String title(ContentResolver resolver, Uri uri) {
        String label = "";
        try (Cursor cursor = resolver.query(uri, new String[]{OpenableColumns.DISPLAY_NAME}, null, null, null)) {
            if (cursor != null && cursor.moveToFirst() && !cursor.isNull(0)) label = cursor.getString(0);
        } catch (RuntimeException ignored) {
            // Some document providers do not expose a display name.
        }
        label = label.replaceFirst("(?i)\\.(pdf|jpe?g|png|webp|mp4|mp3)$", "")
            .replaceAll("[^\\p{L}\\p{N} ._()\\-]", "_").trim();
        if (label.isEmpty()) return "Materi";
        int count = Math.min(48, label.codePointCount(0, label.length()));
        return label.substring(0, label.offsetByCodePoints(0, count));
    }

    private static void verifyPdf(File file) throws IOException {
        ParcelFileDescriptor descriptor = ParcelFileDescriptor.open(file, ParcelFileDescriptor.MODE_READ_ONLY);
        PdfRenderer renderer;
        try {
            renderer = new PdfRenderer(descriptor);
        } catch (IOException | RuntimeException error) {
            descriptor.close();
            throw new IOException("PDF rusak atau dilindungi kata sandi.", error);
        }
        try (PdfRenderer opened = renderer) {
            if (opened.getPageCount() < 1) throw new IOException("PDF tidak memiliki halaman.");
        }
    }
}
