//go:build ignore

// Generador puro en Go de ficheros COFF .syso con el icono melenudos.ico incrustado
// (RT_ICON + RT_GROUP_ICON ID #1) para Windows amd64 y arm64, sin dependencias externas.
package main

import (
	"bytes"
	"encoding/binary"
	"fmt"
	"os"
)

type icoDirEntry struct {
	Width       uint8
	Height      uint8
	ColorCount  uint8
	Reserved    uint8
	Planes      uint16
	BitCount    uint16
	BytesInRes  uint32
	ImageOffset uint32
}

func main() {
	if len(os.Args) != 4 {
		fmt.Fprintf(os.Stderr, "usage: go run gen-winres.go <icon.ico> <amd64|arm64> <out.syso>\n")
		os.Exit(1)
	}
	icoBytes, err := os.ReadFile(os.Args[1])
	if err != nil {
		panic(err)
	}
	arch := os.Args[2]
	outPath := os.Args[3]

	var machine uint16
	var relocType uint16
	switch arch {
	case "amd64":
		machine = 0x8664   // IMAGE_FILE_MACHINE_AMD64
		relocType = 0x0003 // IMAGE_REL_AMD64_ADDR32NB
	case "arm64":
		machine = 0xAA64   // IMAGE_FILE_MACHINE_ARM64
		relocType = 0x0002 // IMAGE_REL_ARM64_ADDR32NB
	default:
		panic("unsupported arch: " + arch)
	}

	if len(icoBytes) < 6 {
		panic("invalid .ico file")
	}
	count := int(binary.LittleEndian.Uint16(icoBytes[4:6]))
	if count == 0 || len(icoBytes) < 6+count*16 {
		panic("corrupt .ico header")
	}

	entries := make([]icoDirEntry, count)
	images := make([][]byte, count)
	for i := 0; i < count; i++ {
		off := 6 + i*16
		var e icoDirEntry
		_ = binary.Read(bytes.NewReader(icoBytes[off:off+16]), binary.LittleEndian, &e)
		entries[i] = e
		end := int(e.ImageOffset) + int(e.BytesInRes)
		if end > len(icoBytes) {
			panic("ico entry out of bounds")
		}
		images[i] = icoBytes[e.ImageOffset:end]
	}

	// Construir RT_GROUP_ICON payload (6 bytes header + count * 14 bytes GRPICONDIRENTRY)
	var grpBuf bytes.Buffer
	_ = binary.Write(&grpBuf, binary.LittleEndian, uint16(0))
	_ = binary.Write(&grpBuf, binary.LittleEndian, uint16(1))
	_ = binary.Write(&grpBuf, binary.LittleEndian, uint16(count))
	for i, e := range entries {
		grpBuf.WriteByte(e.Width)
		grpBuf.WriteByte(e.Height)
		grpBuf.WriteByte(e.ColorCount)
		grpBuf.WriteByte(0)
		planes := e.Planes
		if planes == 0 {
			planes = 1
		}
		bpp := e.BitCount
		if bpp == 0 {
			bpp = 32
		}
		_ = binary.Write(&grpBuf, binary.LittleEndian, planes)
		_ = binary.Write(&grpBuf, binary.LittleEndian, bpp)
		_ = binary.Write(&grpBuf, binary.LittleEndian, e.BytesInRes)
		_ = binary.Write(&grpBuf, binary.LittleEndian, uint16(i+1)) // RT_ICON ID = 1..count
	}
	grpData := grpBuf.Bytes()

	// Construir sección .rsrc con dos tipos: RT_ICON (3) y RT_GROUP_ICON (14)
	rsrc, dataRVAs := buildRsrcSection(images, grpData)
	coff := buildCOFF(machine, relocType, rsrc, dataRVAs)

	if err := os.WriteFile(outPath, coff, 0o644); err != nil {
		panic(err)
	}
	fmt.Printf("Generated %s (%d bytes, %d icon frames, arch=%s)\n", outPath, len(coff), count, arch)
}

func align4(n int) int {
	return (n + 3) &^ 3
}

func buildRsrcSection(icons [][]byte, groupData []byte) ([]byte, []uint32) {
	// Layout of .rsrc:
	// [Root Dir: 16 + 2*8 = 32]
	// [Type 3 (RT_ICON) Dir: 16 + len(icons)*8]
	// [Type 14 (RT_GROUP_ICON) Dir: 16 + 1*8 = 24]
	// [Lang Dirs for each RT_ICON: len(icons) * (16 + 8)]
	// [Lang Dir for RT_GROUP_ICON: 16 + 8 = 24]
	// [Data Entries: (len(icons)+1) * 16]
	// [Raw Data payloads aligned to 4 bytes]
	nIcons := len(icons)
	rootSize := 16 + 2*8
	iconTypeDirOff := rootSize
	iconTypeDirSize := 16 + nIcons*8
	grpTypeDirOff := iconTypeDirOff + iconTypeDirSize
	grpTypeDirSize := 16 + 8

	iconLangBaseOff := grpTypeDirOff + grpTypeDirSize
	langDirSize := 16 + 8
	grpLangOff := iconLangBaseOff + nIcons*langDirSize

	dataEntriesOff := grpLangOff + langDirSize
	nData := nIcons + 1
	rawBaseOff := align4(dataEntriesOff + nData*16)

	rawOffsets := make([]int, nData)
	cur := rawBaseOff
	for i := 0; i < nIcons; i++ {
		rawOffsets[i] = cur
		cur = align4(cur + len(icons[i]))
	}
	rawOffsets[nIcons] = cur
	totalSize := align4(cur + len(groupData))

	buf := make([]byte, totalSize)
	putU16 := func(off int, v uint16) { binary.LittleEndian.PutUint16(buf[off:], v) }
	putU32 := func(off int, v uint32) { binary.LittleEndian.PutUint32(buf[off:], v) }
	writeDir := func(off int, idEntries uint16) {
		putU16(off+12, 0)         // NumberOfNamedEntries
		putU16(off+14, idEntries) // NumberOfIdEntries
	}

	const subDirFlag = uint32(0x80000000)

	// Root dir: type 3 (RT_ICON) & type 14 (RT_GROUP_ICON)
	writeDir(0, 2)
	putU32(16, 3)
	putU32(20, subDirFlag|uint32(iconTypeDirOff))
	putU32(24, 14)
	putU32(28, subDirFlag|uint32(grpTypeDirOff))

	// Type 3 (RT_ICON) dir
	writeDir(iconTypeDirOff, uint16(nIcons))
	for i := 0; i < nIcons; i++ {
		eOff := iconTypeDirOff + 16 + i*8
		putU32(eOff, uint32(i+1))
		putU32(eOff+4, subDirFlag|uint32(iconLangBaseOff+i*langDirSize))
	}

	// Type 14 (RT_GROUP_ICON) dir (ID #1)
	writeDir(grpTypeDirOff, 1)
	putU32(grpTypeDirOff+16, 1)
	putU32(grpTypeDirOff+20, subDirFlag|uint32(grpLangOff))

	// Lang dirs (0x0409 en-US)
	for i := 0; i < nIcons; i++ {
		lOff := iconLangBaseOff + i*langDirSize
		writeDir(lOff, 1)
		putU32(lOff+16, 0x0409)
		putU32(lOff+20, uint32(dataEntriesOff+i*16))
	}
	writeDir(grpLangOff, 1)
	putU32(grpLangOff+16, 0x0409)
	putU32(grpLangOff+20, uint32(dataEntriesOff+nIcons*16))

	// Data entries + reloc offsets (first uint32 of each 16-byte IMAGE_RESOURCE_DATA_ENTRY)
	relocOffsets := make([]uint32, 0, nData)
	for i := 0; i < nIcons; i++ {
		dOff := dataEntriesOff + i*16
		putU32(dOff, uint32(rawOffsets[i]))
		putU32(dOff+4, uint32(len(icons[i])))
		relocOffsets = append(relocOffsets, uint32(dOff))
		copy(buf[rawOffsets[i]:], icons[i])
	}
	dOff := dataEntriesOff + nIcons*16
	putU32(dOff, uint32(rawOffsets[nIcons]))
	putU32(dOff+4, uint32(len(groupData)))
	relocOffsets = append(relocOffsets, uint32(dOff))
	copy(buf[rawOffsets[nIcons]:], groupData)

	return buf, relocOffsets
}

func buildCOFF(machine, relocType uint16, rsrc []byte, relocOffsets []uint32) []byte {
	// COFF Header (20) + 1 Section Header (40) + RawData (len(rsrc)) + Relocs (len*10) + 1 Symbol (18) + StringTable (4)
	const (
		coffHeaderSize = 20
		secHeaderSize  = 40
		relocSize      = 10
		symSize        = 18
	)
	rawPtr := uint32(coffHeaderSize + secHeaderSize)
	relocPtr := rawPtr + uint32(len(rsrc))
	symPtr := relocPtr + uint32(len(relocOffsets)*relocSize)

	var out bytes.Buffer
	// COFF File Header
	_ = binary.Write(&out, binary.LittleEndian, machine)
	_ = binary.Write(&out, binary.LittleEndian, uint16(1)) // NumberOfSections
	_ = binary.Write(&out, binary.LittleEndian, uint32(0)) // TimeDateStamp
	_ = binary.Write(&out, binary.LittleEndian, symPtr)    // PointerToSymbolTable
	_ = binary.Write(&out, binary.LittleEndian, uint32(1)) // NumberOfSymbols
	_ = binary.Write(&out, binary.LittleEndian, uint16(0)) // SizeOfOptionalHeader
	_ = binary.Write(&out, binary.LittleEndian, uint16(0)) // Characteristics

	// Section Header: ".rsrc\0\0\0"
	secName := [8]byte{'.', 'r', 's', 'r', 'c', 0, 0, 0}
	out.Write(secName[:])
	_ = binary.Write(&out, binary.LittleEndian, uint32(0))                  // VirtualSize
	_ = binary.Write(&out, binary.LittleEndian, uint32(0))                  // VirtualAddress
	_ = binary.Write(&out, binary.LittleEndian, uint32(len(rsrc)))          // SizeOfRawData
	_ = binary.Write(&out, binary.LittleEndian, rawPtr)                     // PointerToRawData
	_ = binary.Write(&out, binary.LittleEndian, relocPtr)                   // PointerToRelocations
	_ = binary.Write(&out, binary.LittleEndian, uint32(0))                  // PointerToLinenumbers
	_ = binary.Write(&out, binary.LittleEndian, uint16(len(relocOffsets)))  // NumberOfRelocations
	_ = binary.Write(&out, binary.LittleEndian, uint16(0))                  // NumberOfLinenumbers
	_ = binary.Write(&out, binary.LittleEndian, uint32(0x40000040))         // CNT_INITIALIZED_DATA | MEM_READ

	// Section raw data
	out.Write(rsrc)

	// Relocations (each points to symbol index 0: ".rsrc")
	for _, rvaOff := range relocOffsets {
		_ = binary.Write(&out, binary.LittleEndian, rvaOff)    // VirtualAddress
		_ = binary.Write(&out, binary.LittleEndian, uint32(0)) // SymbolTableIndex (.rsrc)
		_ = binary.Write(&out, binary.LittleEndian, relocType) // Type
	}

	// Symbol table: 1 section symbol ".rsrc"
	out.Write(secName[:])
	_ = binary.Write(&out, binary.LittleEndian, uint32(0)) // Value
	_ = binary.Write(&out, binary.LittleEndian, int16(1))  // SectionNumber (1-based)
	_ = binary.Write(&out, binary.LittleEndian, uint16(0)) // Type
	out.WriteByte(3)                                       // StorageClass = IMAGE_SYM_CLASS_STATIC
	out.WriteByte(0)                                       // NumberOfAuxSymbols

	// String table (empty: 4-byte length = 4)
	_ = binary.Write(&out, binary.LittleEndian, uint32(4))

	return out.Bytes()
}
